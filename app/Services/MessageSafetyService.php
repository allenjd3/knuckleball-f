<?php

namespace App\Services;

use App\Enums\MessagePrivacy;
use App\Enums\MessageReportReason;
use App\Enums\OfferStatus;
use App\Enums\Role;
use App\Exceptions\MarketplaceException;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageReport;
use App\Models\Offer;
use App\Models\User;
use App\Notifications\MessageReportReceived;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Who may message whom, and what members can do about unwanted messages.
 */
class MessageSafetyService
{
    private const TRANSCRIPT_LIMIT = 50;

    public function block(User $blocker, User $blocked): void
    {
        if ($blocker->is($blocked)) {
            throw new MarketplaceException("You can't block yourself.");
        }

        DB::transaction(function () use ($blocker, $blocked): void {
            $blocker->blockedUsers()->syncWithoutDetaching([$blocked->id]);

            Offer::query()
                ->where('status', OfferStatus::Pending->value)
                ->where(fn ($query) => $query
                    ->where(fn ($q) => $q->where('from_user_id', $blocker->id)->where('to_user_id', $blocked->id))
                    ->orWhere(fn ($q) => $q->where('from_user_id', $blocked->id)->where('to_user_id', $blocker->id)))
                ->update(['status' => OfferStatus::Withdrawn->value, 'responded_at' => now()]);
        });
    }

    public function unblock(User $blocker, User $blocked): void
    {
        $blocker->blockedUsers()->detach($blocked->id);
    }

    public function report(Conversation $conversation, User $reporter, MessageReportReason $reason, ?string $details): MessageReport
    {
        if (! $conversation->hasParticipant($reporter)) {
            throw new MarketplaceException("You're not part of this conversation.");
        }

        $other = $conversation->participants()->whereKeyNot($reporter->id)->first();

        $transcript = $conversation->messages()
            ->with('user')
            ->latest('id')
            ->limit(self::TRANSCRIPT_LIMIT)
            ->get()
            ->reverse()
            ->map(fn (Message $message): array => [
                'user_id' => $message->user_id,
                'name' => $message->user?->name,
                'body' => $message->body,
                'sent_at' => $message->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $report = MessageReport::updateOrCreate(
            ['conversation_id' => $conversation->id, 'reporter_id' => $reporter->id, 'resolved_at' => null],
            [
                'reported_user_id' => $other?->id,
                'reason' => $reason,
                'details' => filled($details) ? trim((string) $details) : null,
                'transcript' => $transcript,
            ],
        );

        if ($report->wasRecentlyCreated) {
            Notification::send(User::query()->where('role', Role::ADMIN->value)->get(), new MessageReportReceived($report));
        }

        return $report;
    }

    /**
     * Opening a direct conversation from scratch.
     */
    public function ensureCanStart(User $from, User $to): void
    {
        $this->ensureNotBlocked($from, $to);

        if (! $to->isPublished() || ! $to->acceptsMessagesFrom($from)) {
            throw new MarketplaceException("{$to->name} isn't accepting messages.");
        }
    }

    /**
     * Writing in an existing conversation. A member who has written, made an
     * offer or listed the card has invited the reply, so only a block stops it.
     */
    public function ensureCanWrite(Conversation $conversation, User $from): void
    {
        $to = $conversation->participants()->whereKeyNot($from->id)->first();

        if (! $to) {
            throw new MarketplaceException('This member is no longer on Knuckleball.');
        }

        $this->ensureNotBlocked($from, $to);

        $invited = $conversation->userCard?->user_id === $to->id
            || $conversation->messages()->where('user_id', $to->id)->exists()
            || $conversation->offers()->where('from_user_id', $to->id)->exists();

        if (! $invited) {
            $this->ensureCanStart($from, $to);
        }
    }

    public function ensureNotBlocked(User $from, User $to): void
    {
        if ($from->hasBlocked($to)) {
            throw new MarketplaceException("You blocked {$to->name}. Unblock them to send a message.");
        }

        if ($to->hasBlocked($from)) {
            throw new MarketplaceException("{$to->name} isn't accepting messages.");
        }
    }

    public function updatePrivacy(User $user, MessagePrivacy $privacy): void
    {
        $user->update(['message_privacy' => $privacy]);
    }

    /**
     * Messages are text only: no embedded image data and no links to pictures.
     */
    private function ensureTextOnly(?string $text): void
    {
        if (blank($text)) {
            return;
        }

        $hosts = implode('|', array_map(fn (string $host) => preg_quote($host, '/'), self::IMAGE_HOSTS));

        $patterns = [
            '/data:\s*image\//i',
            '/<\s*img\b/i',
            '/!\[[^\]]*\]\(/',
            '/(?:https?:\/\/|www\.|[a-z0-9-]+\.[a-z]{2,}\/)\S*\.(?:jpe?g|png|gif|webp|heic|heif|avif|bmp|tiff?|svg)(?![a-z0-9])/i',
            "/(?<![a-z0-9-])(?:[a-z0-9-]+\.)*(?:{$hosts})(?![a-z0-9.-]*[a-z0-9])/i",
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, (string) $text)) {
                throw new MarketplaceException("Images can't be shared in messages. Remove the image or link and try again.");
            }
        }
    }
}
