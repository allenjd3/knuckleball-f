<?php

namespace App\Observers;

use App\Enums\TtmStatus;
use App\Jobs\NotifyWatchersOfReturnJob;
use App\Models\PostalMail;
use App\Models\UserCard;

/**
 * Keeps "My Collection" in step with the TTM log: when a member logs a
 * return, their in-the-mail cards of that player flip to signed (or RTS),
 * and Pro members watching that player get a push notification.
 */
class PostalMailObserver
{
    public function created(PostalMail $postalMail): void
    {
        if ($postalMail->returned_date || $postalMail->is_failed) {
            $this->syncReturn($postalMail);
        }
    }

    public function updated(PostalMail $postalMail): void
    {
        $becameReturned = $postalMail->wasChanged('returned_date') && $postalMail->returned_date;
        $becameFailed = $postalMail->wasChanged('is_failed') && $postalMail->is_failed;

        if ($becameReturned || $becameFailed) {
            $this->syncReturn($postalMail);
        }
    }

    private function syncReturn(PostalMail $postalMail): void
    {
        $playerId = $postalMail->playerId();

        if (! $playerId) {
            return;
        }

        UserCard::query()
            ->where('user_id', $postalMail->user_id)
            ->where('player_id', $playerId)
            ->where('ttm_status', TtmStatus::Sent->value)
            ->update([
                'ttm_status' => $postalMail->is_failed ? TtmStatus::Rts->value : TtmStatus::Signed->value,
                'returned_at' => $postalMail->returned_date ?? now(),
                'updated_at' => now(),
            ]);

        if (! $postalMail->is_failed) {
            NotifyWatchersOfReturnJob::dispatch($postalMail->id);
        }
    }
}
