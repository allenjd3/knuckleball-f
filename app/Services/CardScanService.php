<?php

namespace App\Services;

use App\Enums\SetGoalType;
use App\Enums\TtmStatus;
use App\Enums\UserCardSource;
use App\Exceptions\CardNotRecognizedException;
use App\Exceptions\EmailNotVerifiedException;
use App\Exceptions\FreeScanLimitReachedException;
use App\Models\User;
use App\Models\UserCard;
use App\Models\UserTrackedSet;
use App\Services\CardIntelligence\CardMarketPricingService;
use App\Services\CardIntelligence\CardRecognitionService;
use App\Services\CardIntelligence\Data\CardPriceQuote;
use App\Services\CardIntelligence\Data\RecognizedCard;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Photo in, collection card out: recognition → pricing → player match →
 * set slotting, all counted against the free tier's monthly scan cap.
 */
class CardScanService
{
    public function __construct(
        private CardRecognitionService $recognition,
        private CardMarketPricingService $pricing,
        private CardCatalogMatcher $matcher,
        private ScannedPlayerDraft $drafts,
    ) {}

    /**
     * @return array{card: UserCard, recognized: RecognizedCard, price: ?CardPriceQuote}
     */
    public function scan(User $user, UploadedFile $image, ?string $storageLocation = null, bool $autoAddToSet = true, bool $isSigned = false): array
    {
        if (! $user->hasVerifiedEmail()) {
            throw new EmailNotVerifiedException;
        }

        if ($user->hasReachedFreeScanLimit()) {
            throw new FreeScanLimitReachedException((int) config('knuckleball.pro.free_scan_limit'));
        }

        $recognized = $this->recognition->recognize($image->get(), $image->getMimeType() ?? 'image/jpeg');

        if (! $recognized) {
            throw new CardNotRecognizedException;
        }

        $price = $this->pricing->quote($recognized);
        $imagePath = Storage::disk(config('knuckleball.card_images.disk'))
            ->putFile(config('knuckleball.card_images.directory') . '/' . $user->id, $image);

        $card = DB::transaction(function () use ($user, $recognized, $price, $imagePath, $storageLocation, $autoAddToSet, $isSigned) {
            $player = $this->matcher->matchPlayer($recognized->playerName) ?? $this->drafts->create($recognized, $user);
            $set = $this->matcher->resolveSet($recognized, $user, $player);

            if ($set && $autoAddToSet) {
                if ($recognized->cardNumber) {
                    $this->matcher->ensureChecklistSlot($set, $recognized->cardNumber, $recognized->parallel, $player, $recognized->playerName, $user);
                }

                UserTrackedSet::firstOrCreate(
                    ['user_id' => $user->id, 'card_set_id' => $set->id],
                    ['goal_type' => SetGoalType::SignedTtm],
                );
            }

            $card = $user->userCards()->create([
                'player_id' => $player?->id,
                'player_name_raw' => $recognized->playerName,
                'card_set_id' => $set?->id,
                'card_number' => $recognized->cardNumber,
                'parallel' => $recognized->parallel,
                'rarity_label' => $recognized->rarityLabel,
                'source' => UserCardSource::Scanned,
                'ttm_status' => $isSigned ? TtmStatus::Signed : TtmStatus::Unsigned,
                'storage_location' => $storageLocation,
                'estimated_raw_value' => $price?->estimatedRawValue,
                'last_sold_graded_value' => $price?->lastSoldGradedValue(),
                'front_image_path' => $imagePath ?: null,
            ]);

            $user->recordScan();

            return $card;
        });

        return ['card' => $card, 'recognized' => $recognized, 'price' => $price];
    }
}
