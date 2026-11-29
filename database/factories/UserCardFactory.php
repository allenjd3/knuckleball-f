<?php

namespace Database\Factories;

use App\Enums\TtmStatus;
use App\Enums\UserCardSource;
use App\Models\Player;
use App\Models\User;
use App\Models\UserCard;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserCard>
 */
class UserCardFactory extends Factory
{
    protected $model = UserCard::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'player_id' => Player::factory(),
            'card_number' => (string) fake()->numberBetween(1, 700),
            'parallel' => 'Base',
            'source' => UserCardSource::Manual,
            'ttm_status' => TtmStatus::Unsigned,
            'storage_location' => null,
            'estimated_raw_value' => fake()->randomFloat(2, 0.25, 40),
        ];
    }

    public function unsigned(): static
    {
        return $this->state(['ttm_status' => TtmStatus::Unsigned]);
    }

    public function sent(): static
    {
        return $this->state(['ttm_status' => TtmStatus::Sent, 'sent_at' => now()->subWeeks(2)]);
    }

    public function signed(): static
    {
        return $this->state(['ttm_status' => TtmStatus::Signed, 'sent_at' => now()->subWeeks(3), 'returned_at' => now()->subWeek()]);
    }

    public function forSale(?float $askingPrice = 15.00): static
    {
        return $this->state(['is_for_sale_or_trade' => true, 'asking_price' => $askingPrice, 'trade_sale_note' => 'Open to trades']);
    }
}
