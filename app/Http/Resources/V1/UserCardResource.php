<?php

namespace App\Http\Resources\V1;

use App\Models\UserCard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin UserCard
 */
class UserCardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'player_name' => $this->displayName(),
            'player' => PlayerSummaryResource::make($this->whenLoaded('player')),
            'card_set' => CardSetResource::make($this->whenLoaded('cardSet')),
            'set_label' => $this->relationLoaded('cardSet') ? $this->setLabel() : null,
            'card_number' => $this->card_number,
            'parallel' => $this->parallel,
            'rarity_label' => $this->rarity_label,
            'source' => $this->source?->value,
            'ttm_status' => $this->ttm_status->value,
            'ttm_status_label' => $this->ttm_status->label(),
            'storage_location' => $this->storage_location,
            'is_featured' => $this->is_featured,
            'is_for_sale_or_trade' => $this->is_for_sale_or_trade,
            'trade_sale_note' => $this->trade_sale_note,
            'asking_price' => $this->asking_price !== null ? (float) $this->asking_price : null,
            'estimated_raw_value' => $this->estimated_raw_value !== null ? (float) $this->estimated_raw_value : null,
            'last_sold_graded_value' => $this->last_sold_graded_value !== null ? (float) $this->last_sold_graded_value : null,
            'front_image_url' => $this->frontImageUrl(),
            'back_image_url' => $this->backImageUrl(),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'returned_at' => $this->returned_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
