<?php

namespace App\Http\Resources\V1;

use App\Models\InformationRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin InformationRequest
 */
class InformationRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'name' => $this->displayName(),
            'category' => $this->category?->name,
            'player_url' => $this->player?->path(),
            'supporters_count' => $this->whenCounted('supporters'),
            'decline_reason' => $this->decline_reason,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
