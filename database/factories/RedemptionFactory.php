<?php

namespace Database\Factories;

use App\Models\DispenserCompartment;
use App\Models\PointWallet;
use App\Models\Redemption;
use App\Models\Reward;
use App\Models\RfidCard;
use App\RedemptionSource;
use App\RedemptionStatus;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Redemption> */
class RedemptionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $now = now('UTC');

        return [
            'reference' => (string) Str::uuid(),
            'idempotency_key' => (string) Str::uuid(),
            'rfid_card_id' => RfidCard::factory()->active(),
            'student_id' => fn (array $attributes) => RfidCard::query()->findOrFail($attributes['rfid_card_id'])->student_id,
            'wallet_id' => fn (array $attributes) => PointWallet::query()->firstOrCreate(['student_id' => $attributes['student_id']])->id,
            'reward_id' => Reward::factory(),
            'compartment_id' => fn () => DispenserCompartment::query()->where('code', 'A')->sole()->id,
            'source' => RedemptionSource::Website,
            'status' => RedemptionStatus::Cancelled,
            'points_cost' => 30,
            'reward_name_snapshot' => 'Classroom reward',
            'compartment_code_snapshot' => 'A',
            'reserved_at' => $now,
            'expires_at' => $now->copy()->addMinutes(5),
            'cancelled_at' => $now,
        ];
    }
}
