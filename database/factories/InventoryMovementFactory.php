<?php

namespace Database\Factories;

use App\InventoryMovementType;
use App\Models\DispenserCompartment;
use App\Models\InventoryMovement;
use App\Models\Reward;
use App\Models\User;
use App\UserRole;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<InventoryMovement> */
class InventoryMovementFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'compartment_id' => fn (): int => DispenserCompartment::query()->where('code', 'A')->sole()->id,
            'reward_id' => Reward::factory(),
            'actor_id' => User::factory()->state(['role' => UserRole::Teacher]),
            'type' => InventoryMovementType::Restock,
            'quantity_delta' => 1,
            'stock_before' => 0,
            'stock_after' => 1,
            'reason' => 'Initial refill',
        ];
    }
}
