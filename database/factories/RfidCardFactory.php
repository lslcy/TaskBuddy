<?php

namespace Database\Factories;

use App\Models\RfidCard;
use App\Models\User;
use App\RfidCardStatus;
use App\UserRole;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RfidCard> */
class RfidCardFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'student_id' => User::factory()->state(['role' => UserRole::Student]),
            'registered_by' => User::factory()->state(['role' => UserRole::Teacher]),
            'uid' => sprintf('%08X', fake()->unique()->numberBetween(0, 0xFFFFFFFF)),
            'registered_at' => now('UTC'),
        ];
    }

    public function active(): static
    {
        return $this->state(fn (): array => ['status' => RfidCardStatus::Active, 'confirmed_at' => now('UTC')]);
    }
}
