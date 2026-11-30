<?php

namespace App\Services\CardIntelligence\Drivers;

use App\Services\CardIntelligence\Contracts\CardRecognitionDriver;
use App\Services\CardIntelligence\Data\RecognizedCard;
use Illuminate\Support\Facades\Http;

/**
 * Ximilar Collectibles Recognition (POST /collectibles/v2/sport_id) —
 * fallback provider. Per the Ximilar docs the card's details live in
 * records[0]._objects[name=Card]._identification.best_match with
 * name, year, company, set_name, sub_set, card_number and card_type.
 * The service requires a Ximilar Business 100K plan or higher.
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
            ])
            ->throw();

        $card = collect($response->json('records.0._objects', []))
            ->first(fn ($object) => filled(data_get($object, '_identification.best_match.name')));

        if (! $card) {
            return null;
        }

        $match = $card['_identification']['best_match'];

        return new RecognizedCard(
            playerName: $match['name'],
            year: is_numeric(data_get($match, 'year')) ? (int) $match['year'] : null,
            brand: data_get($match, 'company'),
            setName: data_get($match, 'set_name'),
            externalSetId: null,
            cardNumber: filled(data_get($match, 'card_number')) ? ltrim((string) $match['card_number'], '#') : null,
            parallel: data_get($match, 'sub_set') ?: 'Base',
            rarityLabel: data_get($match, 'card_type'),
            confidence: is_numeric(data_get($card, 'prob')) ? (float) $card['prob'] : null,
            provider: $this->name(),
        );
    }
}
