<?php

namespace Database\Factories;

use App\Enums\InformationRequestStatus;
use App\Enums\InformationRequestType;
use App\Models\Category;
use App\Models\InformationRequest;
use App\Models\Player;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InformationRequest>
 */
class InformationRequestFactory extends Factory
{
    protected $model = InformationRequest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => InformationRequestType::Address,
            'status' => InformationRequestStatus::Open,
            'player_id' => Player::factory()->published(),
            'open_key' => fn (array $attributes) => InformationRequest::addressKey($attributes['player_id']),
        ];
    }

    public function missingPlayer(?string $name = null): static
    {
        return $this->state(fn () => [
            'type' => InformationRequestType::Player,
            'player_id' => null,
            'player_name' => $name ?? fake()->name(),
            'category_id' => Category::factory(),
            'open_key' => 'player:' . fake()->unique()->uuid(),
        ]);
    }
}
