<?php

namespace App\Http\Resources\V1;

use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Conversation
 */
class ConversationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $other = $this->relationLoaded('participants') ? $this->otherParticipant($user) : null;

        return [
            'id' => $this->id,
            'other' => $other ? [
                'id' => $other->id,
                'name' => $other->name,
                'handle' => $other->handle,
                'profile_photo_url' => $other->profile_photo_url,
            ] : null,
            'card' => $this->whenLoaded('userCard', fn () => $this->userCard ? UserCardResource::make($this->userCard)->resolve($request) : null),
            'latest_message' => $this->whenLoaded('latestMessage', fn () => $this->latestMessage ? MessageResource::make($this->latestMessage)->resolve($request) : null),
            'unread_count' => $this->unreadCountFor($user),
            'last_message_at' => $this->last_message_at?->toIso8601String(),
        ];
    }
}
