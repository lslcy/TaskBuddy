<?php

namespace Database\Factories;

use App\Models\RfidCard;
use App\Models\RfidCardEvent;
use App\RfidCardEventType;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RfidCardEvent> */
class RfidCardEventFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'rfid_card_id' => RfidCard::factory(),
            'actor_id' => fn (array $attributes) => RfidCard::query()->findOrFail($attributes['rfid_card_id'])->registered_by,
            'type' => RfidCardEventType::Requested,
        ];
    }
}
