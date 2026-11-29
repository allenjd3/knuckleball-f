<?php

namespace App\Services\CardIntelligence\Drivers;

use App\Services\CardIntelligence\Contracts\CardRecognitionDriver;
use App\Services\CardIntelligence\Data\RecognizedCard;
use Illuminate\Support\Facades\Http;

/**
 * Ximilar Collectibles API — fallback card identification provider.
 */
class XimilarRecognitionDriver implements CardRecognitionDriver
{
    public function name(): string
    {
        return 'ximilar';
    }

    public function isConfigured(): bool
    {
        return filled(config('services.ximilar.token'));
    }

    public function recognize(string $imageContents, string $mimeType = 'image/jpeg'): ?RecognizedCard
    {
        $response = Http::baseUrl(config('services.ximilar.base_url'))
            ->withHeaders(['Authorization' => 'Token ' . config('services.ximilar.token')])
            ->timeout(config('services.ximilar.timeout'))
            ->acceptJson()
            ->post('/sport_id', [
                'records' => [['_base64' => base64_encode($imageContents)]],
                'pricing' => false,
            ])
            ->throw();

        $match = $response->json('records.0._objects.0._identification.best_match');

        if (! is_array($match) || blank(data_get($match, 'name'))) {
            return null;
        }

        $setName = data_get($match, 'set_name');
        $year = data_get($match, 'year') ? (int) data_get($match, 'year') : null;
        $brand = data_get($match, 'company') ?? data_get($match, 'brand');

        return new RecognizedCard(
            playerName: data_get($match, 'name'),
            year: $year,
            brand: $brand,
            setName: $setName,
            externalSetId: data_get($match, 'set_id') ? 'ximilar:' . data_get($match, 'set_id') : null,
            cardNumber: data_get($match, 'card_number') ? ltrim((string) data_get($match, 'card_number'), '#') : null,
            parallel: data_get($match, 'sub_set') ?: 'Base',
            rarityLabel: data_get($match, 'rarity'),
            confidence: data_get($response->json('records.0._objects.0'), 'prob'),
            provider: $this->name(),
        );
    }
}
