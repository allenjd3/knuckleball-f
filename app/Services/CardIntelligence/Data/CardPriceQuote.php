<?php

namespace App\Services\CardIntelligence\Data;

final readonly class CardPriceQuote
{
    public function __construct(
        public ?float $estimatedRawValue,
        public ?float $psa10Value = null,
        public ?float $bgs95Value = null,
        public ?int $annualSalesVolume = null,
        public ?string $productId = null,
        public string $provider = 'unknown',
    ) {}

    /**
     * The best graded comp available, preferring PSA 10.
     */
    public function lastSoldGradedValue(): ?float
    {
        return $this->psa10Value ?? $this->bgs95Value;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'estimated_raw_value' => $this->estimatedRawValue,
            'psa_10' => $this->psa10Value,
            'bgs_9_5' => $this->bgs95Value,
            'annual_sales_volume' => $this->annualSalesVolume,
            'provider' => $this->provider,
        ];
    }
}
