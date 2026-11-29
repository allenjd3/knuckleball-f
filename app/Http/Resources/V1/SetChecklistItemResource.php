<?php

namespace App\Http\Resources\V1;

use App\Models\SetChecklistItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SetChecklistItem
 */
class SetChecklistItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'card_number' => $this->card_number,
            'parallel' => $this->parallel,
            'player_id' => $this->player_id,
            'player_name' => $this->relationLoaded('player') && $this->player ? $this->player->name : $this->player_name_raw,
        ];
    }
}
