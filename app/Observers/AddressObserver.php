<?php

namespace App\Observers;

use App\Models\Address;
use App\Models\Player;
use App\Services\InformationRequestService;

/**
 * Closes a player's address request once editors publish an address.
 */
class AddressObserver
{
    public function saved(Address $address): void
    {
        $isLive = $address->published_at !== null && $address->published_at->lessThanOrEqualTo(now()) && ! $address->rejected && ! $address->isExpired();

        if (! $isLive || ! ($address->wasRecentlyCreated || $address->wasChanged())) {
            return;
        }

        $player = $address->signer?->signable;

        if ($player instanceof Player) {
            app(InformationRequestService::class)->fulfillAddressRequests($player, auth()->user());
        }
    }
}
