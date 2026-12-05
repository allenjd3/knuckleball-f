<?php

namespace App\Actions;

use App\Enums\FailureReason;
use App\Models\Address;
use App\Models\PostalMail;
use App\Models\Signer;
use Carbon\CarbonInterface;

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
            $address->rts_expired_at = now();
        }

        if (! $address->isDirty()) {
            return;
        }

        $address->save();

        if ($address->rts_expired_at) {
            self::flagFallback($signer);
        }
    }

    /**
     * An admin confirmed the address: clear the flag, undo an expiry the reports set,
     * and start counting reports afresh. An expiry an admin set by hand is kept.
     */
    public static function restore(Address $address): void
    {
        $address->rts_flagged_at = null;
        $address->rts_counted_from = now();

        if ($address->rts_expired_at) {
            $address->expires_at = null;
            $address->rts_expired_at = null;
        }

        $address->save();
    }

    /**
     * Run the check when a send has just been saved as a new return-to-sender report.
     * Saves that leave an existing report alone (e.g. a comment edit) don't re-check,
     * so an address an admin restored isn't expired again without a new report.
     */
    public static function afterFailure(PostalMail $postalMail): void
    {
        $isNewReport = $postalMail->wasRecentlyCreated || $postalMail->wasChanged(['is_failed', 'failure_reason', 'date_sent']);

        if ($isNewReport && $postalMail->is_failed && $postalMail->failure_reason === FailureReason::ReturnToSender && $postalMail->signer) {
            self::execute($postalMail->signer);
        }
    }

    /**
     * Distinct collectors whose sends came back return to sender, counting from when the address
     * was published, or from when it was restored or took over from an expired address.
     */
    public static function reportCount(Address $address): int
    {
        return PostalMail::query()
            ->where('signer_id', $address->signer_id)
            ->where('is_failed', true)
            ->where('failure_reason', FailureReason::ReturnToSender)
            ->where('date_sent', '>=', self::countingStartsAt($address))
            ->distinct()
            ->count('user_id');
    }

    /**
     * An older address that takes over from an expired one hasn't been confirmed, so flag it
     * and count reports against it only from now, not ones about the address it replaced.
     */
    private static function flagFallback(Signer $signer): void
    {
        $signer->currentAddress()?->update([
            'rts_flagged_at' => now(),
            'rts_counted_from' => now(),
        ]);
    }

    private static function countingStartsAt(Address $address): CarbonInterface
    {
        $publishedAt = $address->published_at ?? $address->created_at;

        return collect([$publishedAt, $address->rts_counted_from])
            ->filter()
            ->max()
            ->copy()
            ->startOfDay();
    }
}
