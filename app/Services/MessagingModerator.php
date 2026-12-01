<?php

namespace App\Services;

use App\Enums\MessageReportReason;
use App\Enums\MessageViolation;
use App\Enums\Role;
use App\Exceptions\MarketplaceException;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageReport;
use App\Models\MessageStrike;
use App\Models\ModerationAction;
use App\Models\User;
use App\Notifications\MessageReportReceived;
use App\Notifications\MessagingSuspended;
use App\Support\CanonicalEmail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Keeps abusive members from using messages: limits, strikes and suspensions.
 */
class MessagingModerator
{
    private const DAY = 86400;

    public function __construct(private MessageContentFilter $filter) {}

    public function ensureGoodStanding(User $user): void
    {
        if ($notice = $this->standingNotice($user)) {
            throw new MarketplaceException($notice);
        }

        if (! $user->messaging_rules_accepted_at) {
            throw new MarketplaceException('Read and accept the messaging rules first.');
        }
    }

    public function standingNotice(User $user): ?string
    {
        if (! $user->hasVerifiedEmail()) {
            return 'Confirm your email to send messages. Check your inbox for the link.';
        }

        if (! $user->isPublished()) {
            return "Your account can't send messages.";
        }

        if (! $user->isMessagingSuspended()) {
            return null;
        }

        return $user->isMessagingBanned()
            ? 'Your messaging has been turned off for breaking the messaging rules.'
            : 'Your messaging is paused until ' . $user->messaging_suspended_until->format('M j, Y g:i A') . ' UTC for breaking the messaging rules.';
    }

    public function acceptRules(User $user): void
    {
        $user->update(['messaging_rules_accepted_at' => now()]);
    }

    /**
     * Counts a brand new conversation against the member's daily limit.
     */
    public function ensureMayStart(User $user): void
    {
        $limit = $this->limits($user)['conversations_per_day'];

        if (! RateLimiter::attempt("messaging-start:{$user->id}", $limit, fn () => true, self::DAY)) {
            throw new MarketplaceException("You've started a lot of conversations today. Try again tomorrow.");
        }
    }

    public function ensureMayWrite(Conversation $conversation, User $user, string $body): void
    {
        $this->ensureAnswered($conversation, $user);
        $this->ensureNotMassMessage($conversation, $user, $body);

        $withinMinute = RateLimiter::attempt("messaging-minute:{$user->id}", config('messaging.limits.messages_per_minute'), fn () => true);
        $withinDay = $withinMinute && RateLimiter::attempt("messaging-day:{$user->id}", $this->limits($user)['messages_per_day'], fn () => true, self::DAY);

        if (! $withinDay) {
            throw new MarketplaceException("You're sending messages too quickly. Try again later.");
        }
    }

    public function ensureAllowed(?string $text, User $author, ?Conversation $conversation): void
    {
        if ($violation = $this->filter->violation($text)) {
            $this->refuse($violation, $author, $conversation, (string) $text);
        }
    }

    public function suspend(User $user, ?Carbon $until, ?User $admin, ?string $note = null, ?MessageReport $report = null): void
    {
        DB::transaction(function () use ($user, $until, $admin, $note, $report): void {
            $user->update(['messaging_suspended_until' => $until ?? User::messagingBanDate()]);

            if ($until === null) {
                DB::table('blocked_emails')->insertOrIgnore(['email_hash' => CanonicalEmail::hash($user->email), 'created_at' => now(), 'updated_at' => now()]);
            }

            ModerationAction::create([
                'user_id' => $user->id,
                'admin_id' => $admin?->id,
                'message_report_id' => $report?->id,
                'action' => ModerationAction::SUSPENDED,
                'note' => $note,
                'until' => $until,
            ]);
        });

        $user->notify(new MessagingSuspended($until));
    }

    public function lift(User $user, User $admin, ?string $note = null): void
    {
        DB::transaction(function () use ($user, $admin, $note): void {
            $user->update(['messaging_suspended_until' => null]);
            $user->messageStrikes()->delete();
            DB::table('blocked_emails')->where('email_hash', CanonicalEmail::hash($user->email))->delete();

            ModerationAction::create([
                'user_id' => $user->id,
                'admin_id' => $admin->id,
                'action' => ModerationAction::LIFTED,
                'note' => $note,
            ]);
        });
    }

    /**
     * @return array{conversations_per_day: int, messages_per_day: int}
     */
    private function limits(User $user): array
    {
        $isNew = $user->created_at?->gt(now()->subDays(config('messaging.new_account_days'))) ?? true;

        return config('messaging.limits.' . ($isNew ? 'new' : 'established'));
    }

    private function ensureAnswered(Conversation $conversation, User $user): void
    {
        $answered = $conversation->messages()->where('user_id', '!=', $user->id)->exists()
            || $conversation->offers()->where('from_user_id', '!=', $user->id)->exists();

        if (! $answered && $conversation->messages()->count() >= config('messaging.limits.unanswered')) {
            throw new MarketplaceException('Wait for a reply before sending more messages.');
        }
    }

    private function ensureNotMassMessage(Conversation $conversation, User $user, string $body): void
    {
        $body = $this->fingerprint($body);

        if (mb_strlen($body) < 20) {
            return;
        }

        $others = Message::query()
            ->where('user_id', $user->id)
            ->where('conversation_id', '!=', $conversation->id)
            ->where('created_at', '>=', now()->subDay())
            ->latest('id')
            ->limit(200)
            ->get(['conversation_id', 'body'])
            ->filter(fn (Message $message): bool => $this->fingerprint($message->body) === $body)
            ->unique('conversation_id')
            ->count();

        if ($others >= config('messaging.limits.same_message_conversations')) {
            $this->refuse(MessageViolation::Duplicate, $user, $conversation, $body);
        }
    }

    private function fingerprint(string $body): string
    {
        return mb_strtolower(preg_replace('/\W+/u', '', $body) ?? $body);
    }

    private function refuse(MessageViolation $violation, User $author, ?Conversation $conversation, string $text): never
    {
        MessageStrike::create([
            'user_id' => $author->id,
            'conversation_id' => $conversation?->id,
            'violation' => $violation,
            'excerpt' => Str::limit($text, 500),
        ]);

        $strikes = $author->messageStrikes()
            ->where('created_at', '>=', now()->subHours(config('messaging.strikes.window_hours')))
            ->count();

        $shouldSuspend = $strikes >= config('messaging.strikes.before_suspension') && ! $author->isMessagingSuspended();

        if ($shouldSuspend) {
            $this->suspend($author, now()->addHours(config('messaging.strikes.suspension_hours')), null, 'Automatic: repeated refused messages');
        }

        if ($shouldSuspend || $violation === MessageViolation::Safety) {
            $this->flag($author, $conversation);
        }

        throw new MarketplaceException($violation->message());
    }

    private function flag(User $author, ?Conversation $conversation): void
    {
        $attempts = $author->messageStrikes()->latest('id')->limit(20)->get()->reverse()
            ->map(fn (MessageStrike $strike): array => [
                'user_id' => $author->id,
                'name' => $author->name,
                'body' => $strike->excerpt,
                'sent_at' => $strike->created_at?->toIso8601String(),
                'refused' => $strike->violation->label(),
            ])
            ->values()
            ->all();

        $report = MessageReport::updateOrCreate(
            ['reported_user_id' => $author->id, 'reason' => MessageReportReason::Automatic->value, 'resolved_at' => null],
            ['conversation_id' => $conversation?->id, 'transcript' => $attempts],
        );

        if ($report->wasRecentlyCreated) {
            Notification::send(User::query()->where('role', Role::ADMIN->value)->get(), new MessageReportReceived($report));
        }
    }
}
