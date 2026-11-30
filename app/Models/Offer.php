<?php

namespace App\Models;

use App\Enums\OfferStatus;
use App\Enums\OfferType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A cash or trade offer on a listed card, made inside a conversation.
 */
class Offer extends Model
{
    protected $guarded = [];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function userCard(): BelongsTo
    {
        return $this->belongsTo(UserCard::class);
    }

    public function fromUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function toUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(TradeReview::class);
    }

    public function counterparty(User $user): ?User
    {
        return match ($user->id) {
            $this->from_user_id => $this->toUser,
            $this->to_user_id => $this->fromUser,
            default => null,
        };
    }

    public function summary(): string
    {
        return $this->type === OfferType::Cash
            ? '$' . number_format((float) $this->amount, 2) . ($this->trade_note ? " · {$this->trade_note}" : '')
            : 'Trade: ' . $this->trade_note;
    }

    protected function casts(): array
    {
        return [
            'type' => OfferType::class,
            'status' => OfferStatus::class,
            'amount' => 'decimal:2',
            'responded_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }
}
