<?php

namespace App\Http\Resources\V1;

use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Message
 */
class MessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'is_mine' => $this->user_id === $request->user()?->id,
            'sender' => ['id' => $this->user_id, 'name' => $this->whenLoaded('user', fn () => $this->user->name)],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
