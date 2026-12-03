<?php

namespace Database\Factories;

use App\Models\CatalogCard;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CatalogCard>
 */
class CatalogCardFactory extends Factory
{
    protected $model = CatalogCard::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $player = fake()->name();
        $year = fake()->numberBetween(1980, 2025);
        $brand = fake()->randomElement(['Topps', 'Donruss', 'Fleer', 'Upper Deck']);
        $number = (string) fake()->numberBetween(1, 792);

        return [
            'lookup_key' => implode('|', [$year, CatalogCard::normalize($brand), 'base set', $number, 'base', CatalogCard::normalize($player)]),
            'player_name' => $player,
            'player_key' => CatalogCard::normalize($player),
            'year' => $year,
            'brand' => $brand,
            'set_name' => 'Base Set',
            'sport' => 'baseball',
            'card_number' => $number,
            'parallel' => 'Base',
            'provider' => 'cardsight',
        ];
    }

    public function priced(float $raw = 2.5, ?int $daysAgo = 1): static
    {
        return $this->state(fn () => [
            'price_quote' => ['estimatedRawValue' => $raw, 'psa10Value' => 40.0, 'bgs95Value' => null, 'annualSalesVolume' => 12, 'productId' => 'p-1', 'provider' => 'sportscardspro'],
            'priced_at' => now()->subDays($daysAgo),
        ]);
    }
}
