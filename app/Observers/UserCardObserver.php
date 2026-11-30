<?php

namespace App\Observers;

use App\Jobs\NotifyListingMatchesJob;
use App\Models\UserCard;

class UserCardObserver
{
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
