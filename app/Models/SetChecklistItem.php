<?php

namespace App\Models;

use Database\Factories\SetChecklistItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One numbered slot in a card set's checklist blueprint.
 */
class SetChecklistItem extends Model
{
    /** @use HasFactory<SetChecklistItemFactory> */
    use HasFactory;

    protected $guarded = [];

    public static function makeSlotKey(?string $cardNumber, ?string $parallel): string
    {
        return strtolower(trim((string) $cardNumber)) . '|' . strtolower(trim($parallel ?: 'Base'));
    }

    public function cardSet(): BelongsTo
    {
        return $this->belongsTo(CardSet::class);
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    public function contributor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'contributed_by_user_id');
    }

    public function slotKey(): string
    {
        return self::makeSlotKey($this->card_number, $this->parallel);
    }
}
