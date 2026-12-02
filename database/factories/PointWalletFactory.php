<?php

namespace Database\Factories;

use App\Models\PointWallet;
use App\Models\User;
use App\UserRole;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PointWallet> */
class PointWalletFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'student_id' => User::factory()->state(['role' => UserRole::Student]),
            'balance' => 0,
        ];
    }
}
