<?php

namespace App\Services\CardIntelligence\Data;

/**
 * Normalized result of identifying a card from a photo, whatever the provider.
 */
final readonly class RecognizedCard
{
    public function __construct(
        public ?string $playerName,
        public ?int $year = null,
        public ?string $brand = null,
        public ?string $setName = null,
        public ?string $externalSetId = null,
        public ?string $cardNumber = null,
        public string $parallel = 'Base',
        public ?string $rarityLabel = null,
        public ?float $confidence = null,
        public string $provider = 'unknown',
        public ?string $externalCardId = null,
        public ?string $externalParallelId = null,
        public ?string $sport = null,
    ) {}

    /**
     * Season releases ("1995-96") are filed under the year they started.
     */
    public static function parseYear(mixed $year): ?int
    {
        return preg_match('/^\s*(\d{4})(?:\s*[-\/–]\s*(?:\d{2}|\d{4}))?\s*$/u', (string) $year, $matches) ? (int) $matches[1] : null;
    }

    public function hasSet(): bool
    {
        return filled($this->setName);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'player_name' => $this->playerName,
            'year' => $this->year,
            'brand' => $this->brand,
            'set_name' => $this->setName,
            'external_set_id' => $this->externalSetId,
            'sport' => $this->sport,
            'card_number' => $this->cardNumber,
            'parallel' => $this->parallel,
            'rarity_label' => $this->rarityLabel,
            'confidence' => $this->confidence,
            'provider' => $this->provider,
        ];
    }
}
