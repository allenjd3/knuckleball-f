<?php

namespace App\Services\Data;

final readonly class MarketplaceReputation
{
    public function __construct(
        public int $completedDeals,
        public int $reviewsCount,
        public ?float $averageRating,
    ) {}

    public function label(): string
    {
        if ($this->completedDeals === 0) {
            return 'New trader';
        }

        $deals = $this->completedDeals . ' ' . str('deal')->plural($this->completedDeals);

        return $this->averageRating !== null
            ? $deals . ' · ' . number_format($this->averageRating, 1) . ' rating'
            : $deals;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'completed_deals' => $this->completedDeals,
            'reviews_count' => $this->reviewsCount,
            'average_rating' => $this->averageRating,
            'label' => $this->label(),
        ];
    }
}
