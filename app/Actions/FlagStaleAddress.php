<?php

namespace App\Actions;

use App\Enums\FailureReason;
use App\Models\Address;
use App\Models\PostalMail;
use App\Models\Signer;

class FlagStaleAddress
{
    /**
     * Distinct collectors reporting return to sender before the address is flagged.
     */
    public const int FLAG_THRESHOLD = 2;

    /**
     * Distinct collectors reporting return to sender before the address is expired.
     */
    public const int EXPIRE_THRESHOLD = 3;

    /**
     * Re-check a signer's current address after a send to them came back return to sender.
     */
    public static function execute(Signer $signer): void
    {
        $address = $signer->currentAddress();

        if (! $address) {
            return;
        }

        $reports = self::reportCount($address);

        if ($reports >= self::FLAG_THRESHOLD && ! $address->rts_flagged_at) {
            $address->rts_flagged_at = now();
        }

        if ($reports >= self::EXPIRE_THRESHOLD) {
            $address->expires_at = now();
        }

        if ($address->isDirty()) {
            $address->save();
        }
    }

    /**
     * Run the check when a send has just been saved as a new return-to-sender report.
     * Saves that leave an existing report alone (e.g. a comment edit) don't re-check,
     * so an address an admin restored isn't expired again without a new report.
     */
    public static function afterFailure(PostalMail $postalMail): void
    {
        $isNewReport = $postalMail->wasRecentlyCreated || $postalMail->wasChanged(['is_failed', 'failure_reason']);

        if ($isNewReport && $postalMail->is_failed && $postalMail->failure_reason === FailureReason::ReturnToSender && $postalMail->signer) {
            self::execute($postalMail->signer);
        }
    }

    /**
     * Distinct collectors whose sends since the address was published came back return to sender.
     */
    public static function reportCount(Address $address): int
    {
        return PostalMail::query()
            ->where('signer_id', $address->signer_id)
            ->where('is_failed', true)
            ->where('failure_reason', FailureReason::ReturnToSender)
            ->where('date_sent', '>=', ($address->published_at ?? $address->created_at)->copy()->startOfDay())
            ->distinct()
            ->count('user_id');
    }
}
