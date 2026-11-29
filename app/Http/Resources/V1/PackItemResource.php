<?php

namespace App\Http\Resources\V1;

use App\Models\PackItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PackItem
 */
class PackItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'player' => PlayerSummaryResource::make($this->whenLoaded('player')),
            'card_set' => CardSetResource::make($this->whenLoaded('cardSet')),
            'card_number' => $this->card_number,
            'notes' => $this->notes,
            'added_by' => $this->whenLoaded('addedBy', fn () => ['id' => $this->addedBy->id, 'name' => $this->addedBy->name, 'handle' => $this->addedBy->handle]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
