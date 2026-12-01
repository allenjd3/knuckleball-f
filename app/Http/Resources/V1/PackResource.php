<?php

namespace App\Http\Resources\V1;

use App\Models\Pack;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Pack
 */
class PackResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->name,
            'description' => $this->description,
            'visibility' => $this->visibility->value,
            'slug' => $this->slug,
            'url' => $this->path(),
            'cover_image_url' => $this->cover_image ? Storage::url($this->cover_image) : null,
            'copied_from_pack_id' => $this->copied_from_pack_id,
            'owner' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'handle' => $this->user->handle,
            ]),
            'is_mine' => $request->user()?->id === $this->user_id,
            'players_count' => $this->whenCounted('players'),
            'items_count' => $this->whenCounted('items'),
            'players' => $this->whenLoaded('players', fn () => $this->players->map(fn ($player) => [
                ...PlayerSummaryResource::make($player)->resolve($request),
                'note' => $player->pivot?->note,
            ])),
            'items' => PackItemResource::collection($this->whenLoaded('items')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
