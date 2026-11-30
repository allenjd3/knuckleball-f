<?php

namespace App\Http\Resources\V1;

use App\Models\Player;
use App\Models\PostalMail;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin PostalMail
 */
class PostalMailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $player = $this->signer?->signable;
        $photo = $this->relationLoaded('cards')
            ? $this->showcasePhotoPath()
            : ($player instanceof Player ? $player->media?->url : null);

        return [
            'id' => $this->id,
            'player' => $player instanceof Player ? PlayerSummaryResource::make($player)->resolve($request) : null,
            'status' => match (true) {
                (bool) $this->is_failed => 'rts',
                $this->returned_date !== null => 'returned',
                default => 'sent',
            },
            'date_sent' => $this->date_sent?->toDateString(),
            'returned_date' => $this->returned_date?->toDateString(),
            'turnaround_days' => $this->returned_date && $this->date_sent ? (int) $this->date_sent->diffInDays($this->returned_date) : null,
            'comment' => $this->comment,
            'is_pinned' => $this->pinned_at !== null,
            'photo_url' => $photo ? Storage::url($photo) : null,
            'url' => route('returns.show', $this->id),
        ];
    }
}
