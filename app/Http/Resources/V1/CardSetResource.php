<?php

namespace App\Http\Resources\V1;

use App\Models\CardSet;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CardSet
 */
class CardSetResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'display_name' => $this->displayName(),
            'year' => $this->year,
            'brand' => $this->manufacturer,
            'sport' => $this->sport,
            'sport_label' => $this->sportLabel(),
            'total_cards' => $this->total_card_count,
            'external_set_id' => $this->external_set_id,
            'allow_public_contributions' => $this->allow_public_contributions,
            'slug' => $this->slug,
            'url' => $this->path(),
            'created_by' => $this->user_id,
            'checklist_items_count' => $this->whenCounted('checklistItems'),
            'trackers_count' => $this->whenCounted('trackers'),
            'checklist' => SetChecklistItemResource::collection($this->whenLoaded('checklistItems')),
        ];
    }
}
