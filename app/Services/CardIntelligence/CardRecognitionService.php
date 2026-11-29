<?php

namespace App\Services\CardIntelligence;

use App\Services\CardIntelligence\Contracts\CardRecognitionDriver;
use App\Services\CardIntelligence\Data\RecognizedCard;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Identifies cards from photos, falling through the configured drivers
 * (CardSight AI first, Ximilar as the fallback) until one returns a match.
 */
class CardRecognitionService
{
    /**
     * @param  array<int, CardRecognitionDriver>  $drivers
     */
    public function __construct(private array $drivers) {}

    public function recognize(string $imageContents, string $mimeType = 'image/jpeg'): ?RecognizedCard
    {
        foreach ($this->drivers as $driver) {
            if (! $driver->isConfigured()) {
                continue;
            }

            try {
                $result = $driver->recognize($imageContents, $mimeType);
            } catch (Throwable $exception) {
                Log::warning('Card recognition driver failed', [
                    'driver' => $driver->name(),
                    'error' => $exception->getMessage(),
                ]);

                continue;
            }

            if ($result) {
                return $result;
            }
        }

        return null;
    }

    /**
     * @return array<int, CardRecognitionDriver>
     */
    public function drivers(): array
    {
        return $this->drivers;
    }
}
