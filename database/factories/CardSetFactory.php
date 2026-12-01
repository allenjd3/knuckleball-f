<?php

namespace Database\Factories;

use App\Models\CardSet;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CardSet>
 */
class CardSetFactory extends Factory
{
    protected $model = CardSet::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->randomElement(['Baseball', 'Update Series', 'Chrome', 'Heritage']),
            'year' => fake()->numberBetween(1980, 2025),
            'manufacturer' => fake()->randomElement(['Topps', 'Donruss', 'Fleer', 'Upper Deck']),
            'total_card_count' => null,
            'is_public' => true,
            'sport' => 'baseball',
        ];
    }

    /**
     * A catalog set sourced from a recognition provider.
     */
    public function catalog(): static
    {
        return $this->state(fn () => ['external_set_id' => 'cardsight:' . fake()->unique()->uuid()]);
    }

    public function private(): static
    {
        return $this->state(['is_public' => false]);
    }
}
