<?php

namespace App\Models;

use App\Enums\CollectionItemType;
use App\Enums\TtmStatus;
use App\Enums\UserCardSource;
use App\Observers\UserCardObserver;
use App\Traits\KeepsTextFamilyFriendly;
use Database\Factories\UserCardFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A physical card in a user's "My Collection".
 */
#[ObservedBy([UserCardObserver::class])]
class UserCard extends Model
{
    /** @use HasFactory<UserCardFactory> */
    use HasFactory;
    use KeepsTextFamilyFriendly;

    protected $guarded = [];

    protected $attributes = [
        'item_type' => 'card',
        'is_custom_private' => false,
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    public function cardSet(): BelongsTo
    {
        return $this->belongsTo(CardSet::class);
    }

    public function scopeWithStatus(Builder $query, TtmStatus $status): Builder
    {
        return $query->where('ttm_status', $status->value);
    }

    public function scopeTradingCards(Builder $query): Builder
    {
        return $query->where('item_type', CollectionItemType::Card->value);
    }

    /**
     * Private custom items are only ever shown to their owner.
     */
    public function scopeVisibleTo(Builder $query, ?User $viewer): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->where('is_custom_private', false)
            ->when($viewer, fn (Builder $query) => $query->orWhere('user_id', $viewer->id)));
    }

    public function isTradingCard(): bool
    {
        return $this->item_type === CollectionItemType::Card;
    }

    public function scopeForSaleOrTrade(Builder $query): Builder
    {
        return $query->where('is_for_sale_or_trade', true);
    }

    public function displayName(): string
    {
        return $this->player?->name ?? $this->player_name_raw ?? 'Unknown player';
    }

    public function setLabel(): ?string
    {
        if (! $this->cardSet) {
            return null;
        }

        return $this->cardSet->displayName();
    }

    /**
     * The owner's own logged TTM return of this player, if the card is signed.
     * Proves the autograph came back through the mail to this member.
     */
    public function provenanceReturn(): ?PostalMail
    {
        if ($this->ttm_status !== TtmStatus::Signed || ! $this->player_id) {
            return null;
        }

        return PostalMail::query()
            ->where('user_id', $this->user_id)
            ->where('is_failed', false)
            ->whereNotNull('returned_date')
            ->whereHas('signer', fn (Builder $query) => $query->where('signable_type', 'player')->where('signable_id', $this->player_id))
            ->latest('returned_date')
            ->first();
    }

    public function frontImageUrl(): ?string
    {
        return $this->front_image_path ? Storage::disk(config('knuckleball.card_images.disk'))->url($this->front_image_path) : null;
    }

    public function backImageUrl(): ?string
    {
        return $this->back_image_path ? Storage::disk(config('knuckleball.card_images.disk'))->url($this->back_image_path) : null;
    }

    /**
     * Move the card through the TTM lifecycle, stamping the matching dates.
     */
    public function transitionTo(TtmStatus $status): void
    {
        $attributes = ['ttm_status' => $status];

        if ($status === TtmStatus::Sent && ! $this->sent_at) {
            $attributes['sent_at'] = now();
        }

        // A card can be signed without ever being mailed (bought or in person).
        $cameBackInTheMail = $status === TtmStatus::Rts || ($status === TtmStatus::Signed && $this->sent_at);

        if ($cameBackInTheMail && ! $this->returned_at) {
            $attributes['returned_at'] = now();
        }

        if ($status === TtmStatus::Unsigned) {
            $attributes['sent_at'] = null;
            $attributes['returned_at'] = null;
        }

        $this->update($attributes);
    }

    protected function casts(): array
    {
        return [
            'item_type' => CollectionItemType::class,
            'is_custom_private' => 'boolean',
            'ttm_status' => TtmStatus::class,
            'source' => UserCardSource::class,
            'is_featured' => 'boolean',
            'is_for_sale_or_trade' => 'boolean',
            'asking_price' => 'decimal:2',
            'estimated_raw_value' => 'decimal:2',
            'last_sold_graded_value' => 'decimal:2',
            'sent_at' => 'datetime',
            'returned_at' => 'datetime',
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function familyFriendlyAttributes(): array
    {
        return ['story_note', 'trade_sale_note'];
    }
}
