<?php

namespace Database\Factories;

use App\Models\Reward;
use App\Models\User;
use App\UserRole;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Reward> */
class RewardFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'description' => fake()->sentence(),
            'points_cost' => 30,
            'is_active' => true,
            'created_by' => User::factory()->state(['role' => UserRole::Teacher]),
        ];
    }
}
