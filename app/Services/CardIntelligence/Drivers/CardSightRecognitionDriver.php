<?php

namespace App\Services\CardIntelligence\Drivers;

use App\Services\CardIntelligence\Contracts\CardRecognitionDriver;
use App\Services\CardIntelligence\Data\RecognizedCard;
use Illuminate\Support\Facades\Http;

/**
 * CardSight AI — primary card identification provider.
 */
class CardSightRecognitionDriver implements CardRecognitionDriver
{
    public function name(): string
    {
        return 'cardsight';
    }

    public function isConfigured(): bool
    {
        return filled(config('services.cardsight.key'));
    }

    public function recognize(string $imageContents, string $mimeType = 'image/jpeg'): ?RecognizedCard
    {
        $response = Http::baseUrl(config('services.cardsight.base_url'))
            ->withHeaders(['X-API-Key' => config('services.cardsight.key')])
            ->timeout(config('services.cardsight.timeout'))
            ->acceptJson()
            ->attach('image', $imageContents, 'card.jpg', ['Content-Type' => $mimeType])
            ->post('/identify/card')
            ->throw();

        $card = $response->json('detections.0.card')
            ?? $response->json('cards.0')
            ?? $response->json('card');

        if (! is_array($card) || blank(data_get($card, 'name') ?? data_get($card, 'player'))) {
            return null;
        }

        return new RecognizedCard(
            playerName: data_get($card, 'name') ?? data_get($card, 'player'),
            year: ($year = data_get($card, 'year') ?? data_get($card, 'set.year')) ? (int) $year : null,
            brand: data_get($card, 'manufacturer') ?? data_get($card, 'brand') ?? data_get($card, 'set.manufacturer'),
            setName: data_get($card, 'set.name') ?? data_get($card, 'setName') ?? data_get($card, 'releaseName'),
            externalSetId: ($setId = data_get($card, 'set.id') ?? data_get($card, 'setId')) ? 'cardsight:' . $setId : null,
            cardNumber: ($number = data_get($card, 'number') ?? data_get($card, 'cardNumber')) ? (string) $number : null,
            parallel: $this->parallel($card),
            rarityLabel: $this->rarityLabel($card),
            confidence: ($confidence = $response->json('detections.0.confidence') ?? data_get($card, 'confidence')) !== null
                ? (float) $confidence
                : null,
            provider: $this->name(),
        );
    }

    /**
     * @param  array<string, mixed>  $card
     */
    private function parallel(array $card): string
    {
        $parallel = data_get($card, 'parallel');

        if (is_array($parallel)) {
            $parallel = data_get($parallel, 'name');
        }

        return filled($parallel) ? (string) $parallel : 'Base';
    }

    /**
     * @param  array<string, mixed>  $card
     */
    private function rarityLabel(array $card): ?string
    {
        if ($rarity = data_get($card, 'rarity')) {
            return (string) $rarity;
        }

        $numberedTo = data_get($card, 'parallel.numberedTo');

        return $numberedTo ? '/' . $numberedTo : null;
    }
}
