<?php

namespace Database\Factories;

use App\Models\Redemption;
use App\Models\RedemptionEvent;
use App\RedemptionStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RedemptionEvent> */
class RedemptionEventFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'redemption_id' => Redemption::factory(),
            'type' => 'student_cancelled',
            'previous_status' => RedemptionStatus::Reserved,
            'new_status' => RedemptionStatus::Cancelled,
        ];
    }
}
