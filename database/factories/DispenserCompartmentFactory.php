<?php

namespace Database\Factories;

use App\Models\DispenserCompartment;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DispenserCompartment> */
class DispenserCompartmentFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'code' => fake()->randomElement(DispenserCompartment::CODES),
            'reward_id' => null,
            'capacity' => null,
            'stock_quantity' => 0,
            'low_stock_threshold' => 0,
            'is_enabled' => false,
        ];
    }
}
