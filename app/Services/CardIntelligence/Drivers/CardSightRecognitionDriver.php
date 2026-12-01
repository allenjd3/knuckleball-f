<?php

namespace App\Services\CardIntelligence\Drivers;

use App\Services\CardIntelligence\Contracts\CardRecognitionDriver;
use App\Services\CardIntelligence\Data\RecognizedCard;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * CardSight AI (https://api.cardsight.ai, POST /v1/identify/card) — primary
 * card identification provider. Response fields per the CardSight OpenAPI
 * spec: detections[].card.{name, year, manufacturer, releaseName, releaseId,
 * setName, number, numberedTo, attributes, parallelSuggestions} and a
 * High / Medium / Low confidence tier per detection.
 */
class CardSightRecognitionDriver implements CardRecognitionDriver
{
    private const array CONFIDENCE = ['High' => 0.95, 'Medium' => 0.82, 'Low' => 0.62];

    private const array BASE_SET_NAMES = ['base', 'base set'];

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

        $detection = collect($response->json('detections', []))
            ->filter(fn ($detection) => filled(data_get($detection, 'card.name')))
            ->sortByDesc(fn ($detection) => (int) data_get($detection, 'zIndex', 0))
            ->first();

        if (! $detection) {
            Log::info('CardSight found no exact card match', [
                'cardsight_request_id' => $response->json('requestId'),
                'image_bytes' => strlen($imageContents),
                'detected' => $response->json('detectedCount'),
                'identified' => $response->json('identifiedCount'),
                'detections' => collect($response->json('detections', []))->map(fn ($detection) => [
                    'confidence' => data_get($detection, 'confidence'),
                    'year' => data_get($detection, 'card.year'),
                    'release' => data_get($detection, 'card.releaseName'),
                    'set' => data_get($detection, 'card.setName'),
                ])->all(),
                'messages' => $response->json('messages', []),
            ]);

            return null;
        }

        $card = $detection['card'];
        $setName = data_get($card, 'setName');

        return new RecognizedCard(
            playerName: $card['name'],
            year: RecognizedCard::parseYear(data_get($card, 'year')),
            brand: data_get($card, 'manufacturer'),
            setName: data_get($card, 'releaseName') ?? $setName,
            externalSetId: data_get($card, 'releaseId') ? 'cardsight:' . $card['releaseId'] : null,
            cardNumber: filled(data_get($card, 'number')) ? ltrim((string) $card['number'], '#') : null,
            parallel: $this->parallel($card, $setName),
            rarityLabel: $this->rarityLabel($card),
            confidence: self::CONFIDENCE[data_get($detection, 'confidence')] ?? null,
            provider: $this->name(),
            sport: $this->sport(data_get($card, 'segmentId')),
            externalCardId: data_get($card, 'id'),
            externalParallelId: filled(data_get($card, 'parallelSuggestions.0.name')) ? data_get($card, 'parallelSuggestions.0.id') : null,
        );
    }

    /**
     * The best parallel suggestion, otherwise the subset (e.g. "Rookie
     * Variations") when the card isn't from the base set.
     *
     * @param  array<string, mixed>  $card
     */
    private function parallel(array $card, ?string $setName): string
    {
        $suggestion = data_get($card, 'parallelSuggestions.0.name');

        if (filled($suggestion)) {
            return (string) $suggestion;
        }

        if (filled($setName) && ! in_array(mb_strtolower(trim($setName)), self::BASE_SET_NAMES, true)) {
            return $setName;
        }

        return 'Base';
    }

    /**
     * CardSight calls sports "segments" and identifies them by id.
     */
    private function sport(?string $segmentId): ?string
    {
        if (blank($segmentId)) {
            return null;
        }

        try {
            $segments = Cache::remember('cardsight:segments', now()->addDays(30), fn () => Http::baseUrl(config('services.cardsight.base_url'))
                ->withHeaders(['X-API-Key' => config('services.cardsight.key')])
                ->timeout(5)
                ->acceptJson()
                ->get('/catalog/segments', ['take' => 100])
                ->throw()
                ->collect('segments')
                ->mapWithKeys(fn ($segment) => [$segment['id'] => mb_strtolower($segment['name'])])
                ->all());
        } catch (Throwable $exception) {
            Log::warning('CardSight segment lookup failed', ['error' => $exception->getMessage()]);

            return null;
        }

        return $segments[$segmentId] ?? null;
    }

    /**
     * e.g. "Rookie · /25"
     *
     * @param  array<string, mixed>  $card
     */
    private function rarityLabel(array $card): ?string
    {
        $parts = array_filter([
            ...array_map('strval', (array) data_get($card, 'attributes', [])),
            data_get($card, 'numberedTo') ? '/' . data_get($card, 'numberedTo') : null,
        ]);

        return $parts === [] ? null : implode(' · ', $parts);
    }
}
