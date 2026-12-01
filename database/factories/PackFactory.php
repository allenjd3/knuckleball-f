<?php

namespace Database\Factories;

use App\Enums\PackVisibility;
use App\Models\Pack;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pack>
 */
class PackFactory extends Factory
{
    protected $model = Pack::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'visibility' => PackVisibility::Public,
        ];
    }

    public function private(): static
    {
        return $this->state(['visibility' => PackVisibility::Private]);
    }

    public function collaborative(): static
    {
        return $this->state(['visibility' => PackVisibility::Collaborative]);
    }
}
