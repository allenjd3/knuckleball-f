<?php

namespace App\Http\Resources\V1;

use App\Models\Player;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Player
 */
class PlayerSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'url' => $this->path(),
            'photo_url' => $this->relationLoaded('media') && $this->media?->url ? Storage::url($this->media->url) : null,
            'pending_review' => $this->published_at === null,
            'team' => $this->whenLoaded('team', fn () => $this->team?->name),
        ];
    }
}
