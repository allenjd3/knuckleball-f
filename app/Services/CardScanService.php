<?php

namespace App\Services;

use App\Enums\SetGoalType;
use App\Enums\TtmStatus;
use App\Enums\UserCardSource;
use App\Exceptions\CardNotRecognizedException;
use App\Exceptions\EmailNotVerifiedException;
use App\Exceptions\FreeScanLimitReachedException;
use App\Models\CatalogCard;
use App\Models\User;
use App\Models\UserCard;
use App\Models\UserTrackedSet;
use App\Services\CardIntelligence\CardMarketPricingService;
use App\Services\CardIntelligence\CardRecognitionService;
use App\Services\CardIntelligence\CatalogCardIdentifier;
use App\Services\CardIntelligence\Data\CardPriceQuote;
use App\Services\CardIntelligence\Data\RecognizedCard;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Photo in, collection card out: recognition → pricing → player match →
 * set slotting, all counted against the free tier's monthly scan cap.
 * Knuckleball's own catalog answers first, so repeat cards skip the providers.
 */
class CardScanService
{
    public function __construct(
        private CardRecognitionService $recognition,
        private CardMarketPricingService $pricing,
        private CardCatalogMatcher $matcher,
        private ScannedPlayerDraft $drafts,
        private CatalogCardIdentifier $catalog,
    ) {}

    /**
     * @param  array<int, string>  $readText  Lines the phone read off the card, if any.
     * @return array{card: UserCard, recognized: RecognizedCard, price: ?CardPriceQuote}
     */
    public function scan(User $user, UploadedFile $image, ?string $storageLocation = null, bool $autoAddToSet = true, bool $isSigned = false, array $readText = []): array
    {
        if (! $user->hasVerifiedEmail()) {
            throw new EmailNotVerifiedException;
        }

        if ($user->hasReachedFreeScanLimit()) {
            throw new FreeScanLimitReachedException((int) config('knuckleball.pro.free_scan_limit'));
        }

        $catalogCard = $readText ? $this->catalog->identify($readText) : null;
        $recognized = $catalogCard?->toRecognizedCard() ?? $this->recognition->recognize($image->get(), $image->getMimeType() ?? 'image/jpeg');

        if (! $recognized) {
            throw new CardNotRecognizedException;
        }

        $catalogCard ??= CatalogCard::findFor($recognized);
        $fetchedPrice = $catalogCard?->hasFreshPrice() ? null : $this->pricing->quote($recognized);
        $price = $fetchedPrice ?? $catalogCard?->toPriceQuote();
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

        $this->rememberInCatalog($recognized, $fetchedPrice, $card, $imagePath ?: null, $catalogCard);

        return ['card' => $card, 'recognized' => $recognized, 'price' => $price];
    }

    /**
     * Best effort: the member's card is already saved, so a catalog hiccup is only logged.
     */
    private function rememberInCatalog(RecognizedCard $recognized, ?CardPriceQuote $fetchedPrice, UserCard $card, ?string $imagePath, ?CatalogCard $known): void
    {
        try {
            CatalogCard::recordScan($recognized, $fetchedPrice, $card->player, $card->cardSet, $imagePath, $known);
        } catch (Throwable $exception) {
            Log::warning('Could not save a scanned card to the catalog', ['error' => $exception->getMessage()]);
        }
    }
}
