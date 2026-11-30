<?php

namespace App\Http\Resources\V1;

use App\Models\Offer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Offer
 */
class OfferResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $userId = $request->user()?->id;

        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'amount' => $this->amount !== null ? (float) $this->amount : null,
            'trade_note' => $this->trade_note,
            'summary' => $this->summary(),
            'status' => $this->status->value,
            'from_me' => $this->from_user_id === $userId,
            'to_me' => $this->to_user_id === $userId,
            'from' => $this->whenLoaded('fromUser', fn () => ['id' => $this->fromUser->id, 'name' => $this->fromUser->name, 'handle' => $this->fromUser->handle]),
            'created_at' => $this->created_at?->toIso8601String(),
            'responded_at' => $this->responded_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'my_review' => $this->whenLoaded('reviews', fn () => $this->reviews->firstWhere('reviewer_id', $userId)?->only(['rating', 'comment'])),
        ];
    }
}
