<?php

namespace Database\Factories;

use App\Models\CardSet;
use App\Models\SetChecklistItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SetChecklistItem>
 */
class SetChecklistItemFactory extends Factory
{
    protected $model = SetChecklistItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'card_set_id' => CardSet::factory(),
            'card_number' => (string) fake()->unique()->numberBetween(1, 2000),
            'player_id' => null,
            'player_name_raw' => fake()->name(),
            'parallel' => 'Base',
        ];
    }
}
