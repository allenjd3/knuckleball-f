<?php

namespace App\Observers;

use App\Jobs\NotifyListingMatchesJob;
use App\Models\UserCard;

class UserCardObserver
{
    /**
     * Sets hold trading cards only, and a private item cannot be listed.
     */
    public function saving(UserCard $card): void
    {
        if ($card->isTradingCard()) {
            $card->is_custom_private = false;

            return;
        }

        $card->card_set_id = null;
        $card->card_number = null;

        if ($card->is_custom_private) {
            $card->is_for_sale_or_trade = false;
        }
    }

    public function created(UserCard $card): void
    {
        if ($card->is_for_sale_or_trade) {
            NotifyListingMatchesJob::dispatch($card->id);
        }
    }

    public function updated(UserCard $card): void
    {
        if ($card->wasChanged('is_for_sale_or_trade') && $card->is_for_sale_or_trade) {
            NotifyListingMatchesJob::dispatch($card->id);
        }
    }
}
