<?php

namespace App\Http\Resources\V1;

use App\Models\Conversation;
use App\Services\MessagingModerator;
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
                'reputation' => $other->marketplaceReputation()->toArray(),
            ] : null,
            'provenance' => $this->whenLoaded('userCard', function () {
                $return = $this->userCard?->provenanceReturn();

                return $return ? ['postal_mail_id' => $return->id, 'returned_date' => $return->returned_date->toDateString()] : null;
            }),
            'i_blocked' => $other ? $user->hasBlocked($other) : false,
            'standing_notice' => app(MessagingModerator::class)->standingNotice($user),
            'rules_required' => $user->messaging_rules_accepted_at === null,
            'i_own_card' => $this->userCard?->user_id === $user->id,
            'card' => $this->whenLoaded('userCard', fn () => $this->userCard ? UserCardResource::make($this->userCard)->resolve($request) : null),
            'latest_message' => $this->whenLoaded('latestMessage', fn () => $this->latestMessage ? MessageResource::make($this->latestMessage)->resolve($request) : null),
            'unread_count' => $this->unreadCountFor($user),
            'last_message_at' => $this->last_message_at?->toIso8601String(),
        ];
    }
}
