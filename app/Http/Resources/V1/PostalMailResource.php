<?php

namespace App\Http\Resources\V1;

use App\Models\Player;
use App\Models\PostalMail;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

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
            'url' => route('returns.show', $this->id),
        ];
    }
}
