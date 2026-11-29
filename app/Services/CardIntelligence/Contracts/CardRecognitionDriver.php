<?php

namespace App\Services\CardIntelligence\Contracts;

use App\Services\CardIntelligence\Data\RecognizedCard;

interface CardRecognitionDriver
{
    public function name(): string;

    public function isConfigured(): bool;

    /**
     * Identify the card in the given image contents. Returns null when the
     * provider could not make a confident match.
     */
    public function recognize(string $imageContents, string $mimeType = 'image/jpeg'): ?RecognizedCard;
}
