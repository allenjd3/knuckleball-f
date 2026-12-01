<?php

namespace App\Services;

use App\Enums\OfferStatus;
use App\Enums\OfferType;
use App\Exceptions\MarketplaceException;
use App\Jobs\SendExpoPushJob;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Offer;
use App\Models\TradeReview;
use App\Models\User;
use App\Models\UserCard;
use App\Notifications\MarketplaceMessageReceived;
use App\Notifications\MarketplaceOfferUpdated;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Member-to-member messaging and offers. Knuckleball never holds cards or
 * money: members agree a deal here and ship to each other directly.
 */
class MarketplaceService
{
    public function __construct(
        private MessageSafetyService $safety,
        private MessagingModerator $moderator,
    ) {}

    /**
     * Open (or reuse) the conversation between a buyer and the owner of a listed card.
     */
    public function conversationAbout(User $buyer, UserCard $card): Conversation
    {
        if ($card->user_id === $buyer->id) {
            throw new MarketplaceException("That's your own card.");
        }

        if (! $card->is_for_sale_or_trade) {
            throw new MarketplaceException('That card is no longer listed for sale or trade.');
        }

        if ($notice = $this->moderator->standingNotice($buyer)) {
            throw new MarketplaceException($notice);
        }

        $this->safety->ensureNotBlocked($buyer, $card->user);

        return $this->findOrCreate($buyer, $card->user, $card);
    }

    /**
     * Open (or reuse) a direct conversation between two members.
     */
    public function conversationWith(User $from, User $to): Conversation
    {
        if ($from->is($to)) {
            throw new MarketplaceException("You can't message yourself.");
        }

        $existing = $this->existing($from, $to, null);

        if ($existing) {
            return $existing;
        }

        if ($notice = $this->moderator->standingNotice($from)) {
            throw new MarketplaceException($notice);
        }

        $this->safety->ensureCanStart($from, $to);

        return $this->findOrCreate($from, $to, null);
    }

    public function sendMessage(Conversation $conversation, User $sender, string $body): Message
    {
        $this->ensureParticipant($conversation, $sender);

        $body = trim($body);
        if ($body === '') {
            throw new MarketplaceException('Write a message first.');
        }

        $this->moderator->ensureGoodStanding($sender);
        $this->safety->ensureCanWrite($conversation, $sender);
        $this->moderator->ensureAllowed($body, $sender, $conversation);
        $this->moderator->ensureMayWrite($conversation, $sender, $body);

        $message = DB::transaction(function () use ($conversation, $sender, $body) {
            $message = $conversation->messages()->create(['user_id' => $sender->id, 'body' => $body]);
            $conversation->update(['last_message_at' => $message->created_at]);
            $conversation->markReadFor($sender);

            return $message;
        });

        $recipients = $this->recipients($conversation, $sender);
        $recipients->each(fn (User $user) => $user->notify(new MarketplaceMessageReceived($message)));
        $this->push($recipients->all(), $sender->name, Str::limit($body, 120), $conversation);

        return $message;
    }

    public function makeOffer(Conversation $conversation, User $buyer, OfferType $type, ?float $amount, ?string $tradeNote): Offer
    {
        $this->ensureParticipant($conversation, $buyer);

        $card = $conversation->userCard;

        if (! $card) {
            throw new MarketplaceException('Offers can only be made on a listed card.');
        }

        if ($card->user_id === $buyer->id) {
            throw new MarketplaceException("You can't make an offer on your own card.");
        }

        if (! $card->is_for_sale_or_trade) {
            throw new MarketplaceException('That card is no longer listed for sale or trade.');
        }

        if ($type === OfferType::Cash && (! $amount || $amount <= 0)) {
            throw new MarketplaceException('Enter the amount you want to offer.');
        }

        if ($type === OfferType::Trade && blank($tradeNote)) {
            throw new MarketplaceException('Describe what you would trade.');
        }

        $this->moderator->ensureGoodStanding($buyer);
        $this->safety->ensureNotBlocked($buyer, $card->user);
        $this->moderator->ensureAllowed($tradeNote, $buyer, $conversation);

        $offer = DB::transaction(function () use ($conversation, $buyer, $card, $type, $amount, $tradeNote) {
            $conversation->offers()
                ->where('from_user_id', $buyer->id)
                ->where('status', OfferStatus::Pending->value)
                ->update(['status' => OfferStatus::Withdrawn->value, 'responded_at' => now()]);

            $offer = $conversation->offers()->create([
                'user_card_id' => $card->id,
                'from_user_id' => $buyer->id,
                'to_user_id' => $card->user_id,
                'type' => $type,
                'amount' => $type === OfferType::Cash ? $amount : null,
                'trade_note' => filled($tradeNote) ? trim((string) $tradeNote) : null,
                'status' => OfferStatus::Pending,
            ]);

            $conversation->update(['last_message_at' => now()]);

            return $offer;
        });

        $this->notifyOffer($offer, $card->user, "{$buyer->name} made an offer on {$card->displayName()}");

        return $offer;
    }

    public function accept(Offer $offer, User $seller): Offer
    {
        $this->ensureRecipient($offer, $seller);
        $this->ensureStatus($offer, OfferStatus::Pending);

        DB::transaction(function () use ($offer) {
            $offer->update(['status' => OfferStatus::Accepted, 'responded_at' => now()]);

            Offer::query()
                ->where('user_card_id', $offer->user_card_id)
                ->whereKeyNot($offer->id)
                ->where('status', OfferStatus::Pending->value)
                ->update(['status' => OfferStatus::Declined->value, 'responded_at' => now()]);

            $offer->userCard?->update(['is_for_sale_or_trade' => false]);
        });

        $this->notifyOffer($offer, $offer->fromUser, "{$seller->name} accepted your offer");

        return $offer->refresh();
    }

    public function decline(Offer $offer, User $seller): Offer
    {
        $this->ensureRecipient($offer, $seller);
        $this->ensureStatus($offer, OfferStatus::Pending);

        $offer->update(['status' => OfferStatus::Declined, 'responded_at' => now()]);
        $this->notifyOffer($offer, $offer->fromUser, "{$seller->name} declined your offer");

        return $offer;
    }

    public function withdraw(Offer $offer, User $buyer): Offer
    {
        if ($offer->from_user_id !== $buyer->id) {
            throw new MarketplaceException('Only the member who made this offer can withdraw it.');
        }

        $this->ensureStatus($offer, OfferStatus::Pending);
        $offer->update(['status' => OfferStatus::Withdrawn, 'responded_at' => now()]);

        return $offer;
    }

    /**
     * The seller marks the deal done once the card has shipped.
     */
    public function complete(Offer $offer, User $seller): Offer
    {
        $this->ensureRecipient($offer, $seller);
        $this->ensureStatus($offer, OfferStatus::Accepted);

        $offer->update(['status' => OfferStatus::Completed, 'completed_at' => now()]);
        $this->notifyOffer($offer, $offer->fromUser, "{$seller->name} marked your deal as shipped");

        return $offer;
    }

    /**
     * Rate the other member once a deal is completed. One review per member per deal.
     */
    public function review(Offer $offer, User $reviewer, int $rating, ?string $comment): TradeReview
    {
        $counterparty = $offer->counterparty($reviewer);

        if (! $counterparty) {
            throw new MarketplaceException('Only the members in this deal can review it.');
        }

        $this->ensureStatus($offer, OfferStatus::Completed);

        if ($rating < 1 || $rating > 5) {
            throw new MarketplaceException('Choose a rating from 1 to 5.');
        }

        $this->moderator->ensureAllowed($comment, $reviewer, $offer->conversation);

        if ($offer->reviews()->where('reviewer_id', $reviewer->id)->exists()) {
            throw new MarketplaceException("You've already reviewed this deal.");
        }

        return $offer->reviews()->create([
            'reviewer_id' => $reviewer->id,
            'reviewee_id' => $counterparty->id,
            'rating' => $rating,
            'comment' => filled($comment) ? trim((string) $comment) : null,
        ]);
    }

    private function findOrCreate(User $starter, User $other, ?UserCard $card): Conversation
    {
        $existing = $this->existing($starter, $other, $card);

        if ($existing) {
            return $existing;
        }

        $this->moderator->ensureMayStart($starter);

        return DB::transaction(function () use ($starter, $other, $card) {
            $conversation = Conversation::create(['user_card_id' => $card?->id]);
            $conversation->participants()->attach([$starter->id, $other->id]);

            return $conversation;
        });
    }

    private function existing(User $starter, User $other, ?UserCard $card): ?Conversation
    {
        return Conversation::query()
            ->where('user_card_id', $card?->id)
            ->whereHas('participants', fn ($q) => $q->whereKey($starter->id))
            ->whereHas('participants', fn ($q) => $q->whereKey($other->id))
            ->first();
    }

    private function ensureParticipant(Conversation $conversation, User $user): void
    {
        if (! $conversation->hasParticipant($user)) {
            throw new MarketplaceException("You're not part of this conversation.");
        }
    }

    private function ensureRecipient(Offer $offer, User $user): void
    {
        if ($offer->to_user_id !== $user->id) {
            throw new MarketplaceException('Only the card owner can respond to this offer.');
        }
    }

    private function ensureStatus(Offer $offer, OfferStatus $status): void
    {
        if ($offer->status !== $status) {
            throw new MarketplaceException("This offer is already {$offer->status->label()}.");
        }
    }

    /**
     * @return Collection<int, User>
     */
    private function recipients(Conversation $conversation, User $sender)
    {
        return $conversation->participants()->whereKeyNot($sender->id)->get();
    }

    private function notifyOffer(Offer $offer, User $recipient, string $headline): void
    {
        $recipient->notify(new MarketplaceOfferUpdated($offer, $headline));
        $this->push([$recipient], $headline, $offer->summary(), $offer->conversation);
    }

    /**
     * @param  array<int, User>  $users
     */
    private function push(array $users, string $title, string $body, Conversation $conversation): void
    {
        $tokens = collect($users)->pluck('expo_push_token')->filter()->values()->all();

        if ($tokens !== []) {
            SendExpoPushJob::dispatch($tokens, $title, $body, ['type' => 'marketplace', 'conversation_id' => $conversation->id]);
        }
    }
}
