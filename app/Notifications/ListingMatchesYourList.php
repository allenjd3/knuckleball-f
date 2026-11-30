<?php

namespace App\Notifications;

use App\Models\UserCard;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class ListingMatchesYourList extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly UserCard $card, public readonly string $reason) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $this->card->loadMissing(['player', 'user', 'cardSet']);

        return [
            'type' => 'listing_match',
            'player_name' => $this->card->displayName(),
            'player_path' => $this->card->player?->path(),
            'card_label' => trim(($this->card->setLabel() ?? '') . ($this->card->card_number ? " #{$this->card->card_number}" : '')),
            'price_label' => $this->card->asking_price ? '$' . number_format((float) $this->card->asking_price, 2) : 'trade',
            'seller_handle' => $this->card->user->handle,
            'reason' => $this->reason,
            'user_card_id' => $this->card->id,
        ];
    }
}
