<?php

namespace App\Services\CardIntelligence\Drivers;

use App\Services\CardIntelligence\Contracts\CardPricingDriver;
use App\Services\CardIntelligence\Data\CardPriceQuote;
use App\Services\CardIntelligence\Data\RecognizedCard;
use Illuminate\Support\Facades\Http;

/**
 * SportsCardsPro product API. Prices are returned in pennies:
 * `loose-price` is the raw value, `manual-only-price` is PSA 10 and
 * `box-only-price` is the 9.5 grade.
 */
class SportsCardsProPricingDriver implements CardPricingDriver
{
    public function name(): string
    {
        return 'sportscardspro';
    }

    public function isConfigured(): bool
    {
        return filled(config('services.sportscardspro.token'));
    }

    public function quote(RecognizedCard $card): ?CardPriceQuote
    {
        $query = trim(implode(' ', array_filter([
            $card->year,
            $card->brand,
            $card->setName,
            $card->playerName,
            $card->parallel !== 'Base' ? $card->parallel : null,
            $card->cardNumber ? '#' . $card->cardNumber : null,
        ])));

        $response = Http::baseUrl(config('services.sportscardspro.base_url'))
            ->timeout(config('services.sportscardspro.timeout'))
            ->acceptJson()
            ->get('/product', ['t' => config('services.sportscardspro.token'), 'q' => $query])
            ->throw();

        if ($response->json('status') !== 'success') {
            return null;
        }

        return new CardPriceQuote(
            estimatedRawValue: $this->dollars($response->json('loose-price')),
            psa10Value: $this->dollars($response->json('manual-only-price')),
            bgs95Value: $this->dollars($response->json('box-only-price')),
            annualSalesVolume: $response->json('sales-volume') !== null ? (int) $response->json('sales-volume') : null,
            productId: $response->json('id') !== null ? (string) $response->json('id') : null,
            provider: $this->name(),
        );
    }

    private function dollars(mixed $pennies): ?float
    {
        return is_numeric($pennies) && (int) $pennies > 0 ? round(((int) $pennies) / 100, 2) : null;
    }
}
