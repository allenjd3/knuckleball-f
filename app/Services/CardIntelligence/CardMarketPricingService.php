<?php

namespace App\Services\CardIntelligence;

use App\Services\CardIntelligence\Contracts\CardPricingDriver;
use App\Services\CardIntelligence\Data\CardPriceQuote;
use App\Services\CardIntelligence\Data\RecognizedCard;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Market value lookups (raw value, graded comps, sales volume). Pricing is
 * best-effort: a provider outage never blocks adding a card.
 */
class CardMarketPricingService
{
    public function __construct(private ?CardPricingDriver $driver) {}

    public function quote(RecognizedCard $card): ?CardPriceQuote
    {
        if (! $this->driver?->isConfigured() || blank($card->playerName)) {
            return null;
        }

        $cacheKey = 'card-price:v2:' . $this->driver->name() . ':' . md5(json_encode([
            $card->year, $card->brand, $card->setName, $card->playerName, $card->cardNumber, $card->parallel,
            $card->externalCardId, $card->externalParallelId,
        ]));

        try {
            // Cached as plain values: cache.serializable_classes blocks objects.
            $quote = Cache::remember($cacheKey, now()->addHours(12), function () use ($card) {
                $quote = $this->driver->quote($card);

                return $quote ? get_object_vars($quote) : null;
            });

            return $quote ? new CardPriceQuote(...$quote) : null;
        } catch (Throwable $exception) {
            Log::warning('Card pricing driver failed', [
                'driver' => $this->driver->name(),
                'error' => $exception->getMessage(),
            ]);

            return null;
        }
    }
}
