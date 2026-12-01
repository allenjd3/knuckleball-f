<?php

namespace App\Livewire;

use App\Enums\MessageReportReason;
use App\Enums\OfferStatus;
use App\Enums\OfferType;
use App\Exceptions\MarketplaceException;
use App\Models\Conversation;
use App\Services\MarketplaceService;
use App\Services\MessageSafetyService;
use App\Services\MessagingModerator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Validate;
use Livewire\Component;

class ShowConversation extends Component
{
    public Conversation $conversation;

    #[Validate('required|string|max:2000', message: ['body.required' => 'Write a message first.'])]
    public string $body = '';

    public bool $offerFormOpen = false;

    public string $offerType = 'cash';

    public ?string $offerAmount = null;

    public string $offerNote = '';

    public string $error = '';

    public string $notice = '';

    public bool $reportOpen = false;

    public string $reportReason = '';

    public string $reportDetails = '';

    public bool $reportBlock = true;

    /**
     * @var array<int, int> offer id => star rating being written
     */
    public array $reviewRatings = [];

    /**
     * @var array<int, string>
     */
    public array $reviewComments = [];

    public function mount(Conversation $conversation): void
    {
        Gate::authorize('view', $conversation);

        $this->conversation = $conversation;
        $conversation->markReadFor(auth()->user());
    }

    #[Computed]
    public function other()
    {
        return $this->conversation->loadMissing('participants')->otherParticipant(auth()->user());
    }

    #[Computed]
    public function card()
    {
        return $this->conversation->userCard?->loadMissing(['player', 'cardSet', 'user']);
    }

    #[Computed]
    public function isSeller(): bool
    {
        return $this->card?->user_id === auth()->id();
    }

    #[Computed]
    public function canMakeOffer(): bool
    {
        return $this->card !== null && ! $this->isSeller && $this->card->is_for_sale_or_trade;
    }

    /**
     * Messages and offers interleaved in the order they happened.
     *
     * @return Collection<int, array{kind: string, at: Carbon, item: mixed}>
     */
    #[Computed]
    public function timeline(): Collection
    {
        $messages = $this->conversation->messages()->with('user')->get()
            ->map(fn ($message) => ['kind' => 'message', 'at' => $message->created_at, 'item' => $message]);

        $offers = $this->conversation->offers()->with(['fromUser', 'toUser', 'reviews'])->get()
            ->map(fn ($offer) => ['kind' => 'offer', 'at' => $offer->created_at, 'item' => $offer]);

        return $messages->concat($offers)->sortBy(fn ($entry) => [$entry['at']->getTimestamp(), $entry['kind'] === 'offer' ? 1 : 0])->values();
    }

    public function send(MarketplaceService $marketplace): void
    {
        $this->validateOnly('body');

        if ($this->attempt(fn () => $marketplace->sendMessage($this->conversation, auth()->user(), $this->body))) {
            $this->body = '';
        }
    }

    public function makeOffer(MarketplaceService $marketplace): void
    {
        $this->validate([
            'offerType' => ['required', 'in:cash,trade'],
            'offerAmount' => ['nullable', 'required_if:offerType,cash', 'numeric', 'min:0.01', 'max:999999.99'],
            'offerNote' => ['nullable', 'required_if:offerType,trade', 'string', 'max:500'],
        ], [
            'offerAmount.required_if' => 'Enter the amount you want to offer.',
            'offerNote.required_if' => 'Describe what you would trade.',
        ]);

        $made = $this->attempt(fn () => $marketplace->makeOffer(
            $this->conversation,
            auth()->user(),
            OfferType::from($this->offerType),
            $this->offerAmount !== null && $this->offerAmount !== '' ? (float) $this->offerAmount : null,
            $this->offerNote,
        ));

        if ($made) {
            $this->reset('offerFormOpen', 'offerAmount', 'offerNote');
        }
    }

    public function respond(int $offerId, string $action, MarketplaceService $marketplace): void
    {
        $offer = $this->conversation->offers()->findOrFail($offerId);
        $user = auth()->user();

        $this->attempt(fn () => match ($action) {
            'accept' => $marketplace->accept($offer, $user),
            'decline' => $marketplace->decline($offer, $user),
            'withdraw' => $marketplace->withdraw($offer, $user),
            'complete' => $marketplace->complete($offer, $user),
            default => throw new MarketplaceException('Unknown action.'),
        });
    }

    public function review(int $offerId, MarketplaceService $marketplace): void
    {
        $this->validate([
            "reviewRatings.{$offerId}" => ['required', 'integer', 'between:1,5'],
            "reviewComments.{$offerId}" => ['nullable', 'string', 'max:500'],
        ], ["reviewRatings.{$offerId}.required" => 'Choose a rating from 1 to 5.']);

        $offer = $this->conversation->offers()->findOrFail($offerId);

        $this->attempt(fn () => $marketplace->review(
            $offer,
            auth()->user(),
            (int) $this->reviewRatings[$offerId],
            $this->reviewComments[$offerId] ?? null,
        ));
    }

    #[Computed]
    public function hasBlockedOther(): bool
    {
        return $this->other !== null && auth()->user()->hasBlocked($this->other);
    }

    #[Computed]
    public function standingNotice(): ?string
    {
        return app(MessagingModerator::class)->standingNotice(auth()->user());
    }

    public function acceptRules(MessagingModerator $moderator): void
    {
        $moderator->acceptRules(auth()->user());
    }

    public function toggleBlock(MessageSafetyService $safety): void
    {
        abort_unless($this->other, 404);

        $blocked = $this->hasBlockedOther;
        $blocked ? $safety->unblock(auth()->user(), $this->other) : $safety->block(auth()->user(), $this->other);

        $this->error = '';
        $this->notice = $blocked ? "You unblocked {$this->other->name}." : "You blocked {$this->other->name}. Neither of you can message the other.";
        unset($this->hasBlockedOther, $this->timeline);
    }

    public function report(MessageSafetyService $safety): void
    {
        $this->validate([
            'reportReason' => ['required', Rule::enum(MessageReportReason::class)->except([MessageReportReason::Automatic])],
            'reportDetails' => ['nullable', 'string', 'max:1000'],
        ], ['reportReason.required' => 'Choose a reason.']);

        abort_unless(RateLimiter::attempt('report-conversation:' . auth()->id(), 10, fn () => true), 429);

        $safety->report($this->conversation, auth()->user(), MessageReportReason::from($this->reportReason), $this->reportDetails);

        if ($this->reportBlock && $this->other) {
            $safety->block(auth()->user(), $this->other);
        }

        $this->reset('reportOpen', 'reportReason', 'reportDetails');
        $this->notice = 'Thanks. Our team will review this conversation.';
        unset($this->hasBlockedOther, $this->timeline);
    }

    #[Computed]
    public function otherReputation()
    {
        return $this->other?->marketplaceReputation();
    }

    #[Computed]
    public function provenance()
    {
        return $this->card?->provenanceReturn();
    }

    public function render()
    {
        return view('livewire.show-conversation', [
            'pending' => OfferStatus::Pending,
            'accepted' => OfferStatus::Accepted,
        ]);
    }

    private function attempt(callable $action): bool
    {
        $this->error = '';

        try {
            $action();
        } catch (MarketplaceException $exception) {
            $this->error = $exception->getMessage();

            return false;
        }

        unset($this->timeline, $this->card, $this->canMakeOffer);
        $this->conversation->refresh();
        $this->conversation->markReadFor(auth()->user());

        return true;
    }
}
