<?php

namespace App\Services\CardIntelligence\Drivers;

use App\Services\CardIntelligence\Contracts\CardPricingDriver;
use App\Services\CardIntelligence\Data\CardPriceQuote;
use App\Services\CardIntelligence\Data\RecognizedCard;
use Illuminate\Support\Facades\Http;

/**
 * CardSight AI pricing (GET /v1/pricing/{card_id}). Completed auction sales
 * are preferred; when a card has none, Buy It Now asking prices stand in.
 * Only cards CardSight matched exactly carry the id needed for a lookup.
 */
class CardSightPricingDriver implements CardPricingDriver
{
    private const int TIMEOUT_SECONDS = 8;

    private const int MAX_RECORDS = 100;

    public function name(): string
    {
        return 'cardsight';
    }

    public function isConfigured(): bool
    {
        return filled(config('services.cardsight.key'));
    }

    public function quote(RecognizedCard $card): ?CardPriceQuote
    {
        if (blank($card->externalCardId)) {
            return null;
        }

        $response = Http::baseUrl(config('services.cardsight.base_url'))
            ->withHeaders(['X-API-Key' => config('services.cardsight.key')])
            ->timeout(self::TIMEOUT_SECONDS)
            ->acceptJson()
            ->get('/pricing/' . rawurlencode($card->externalCardId), [
                'parallel_id' => $card->externalParallelId ?? 'null',
                'period' => '1y',
                'limit' => self::MAX_RECORDS,
            ])
            ->throw();

        $graded = $response->json('graded') ?? [];
        $raw = $this->typicalPrice($response->json('raw.records') ?? []);
        $psa10 = $this->gradedPrice($graded, 'PSA', '10');
        $bgs95 = $this->gradedPrice($graded, 'BGS', '9.5');

        if ($raw === null && $psa10 === null && $bgs95 === null) {
            return null;
        }

        return new CardPriceQuote(
            estimatedRawValue: $raw,
            psa10Value: $psa10,
            bgs95Value: $bgs95,
            productId: $card->externalCardId,
            provider: $this->name(),
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $graded
     */
    private function gradedPrice(array $graded, string $company, string $grade): ?float
    {
        $records = collect($graded)
            ->filter(fn ($group) => strcasecmp((string) data_get($group, 'company_name'), $company) === 0)
            ->flatMap(fn ($group) => data_get($group, 'grades', []))
            ->filter(fn ($group) => (string) data_get($group, 'grade_value') === $grade)
            ->flatMap(fn ($group) => data_get($group, 'records', []))
            ->all();

        return $this->typicalPrice($records);
    }

    /**
     * Median, so one mislabeled or inflated listing can't skew the value.
     *
     * @param  array<int, array<string, mixed>>  $records
     */
    private function typicalPrice(array $records): ?float
    {
        $priced = collect($records)->filter(fn ($record) => (float) data_get($record, 'price', 0) > 0);
        $sold = $priced->where('listing_type', 'auction');
        $median = ($sold->isNotEmpty() ? $sold : $priced)->median('price');

        return $median !== null ? round((float) $median, 2) : null;
    }
}
