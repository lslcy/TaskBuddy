<?php

namespace App\Services;

use App\Models\DispenserCompartment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

final class RewardAvailability
{
    /** @return Builder<DispenserCompartment> */
    public function listings(): Builder
    {
        return DispenserCompartment::query()
            ->where('is_enabled', true)->whereNotNull('capacity')
            ->whereHas('reward', fn (Builder $reward) => $reward->where('is_active', true))
            ->with('reward');
    }

    public function requireAvailable(string $code, int $quantity = 1, bool $lock = false): DispenserCompartment
    {
        if ($lock && DB::transactionLevel() === 0) {
            throw new LogicException('An inventory transaction is required to lock availability.');
        }

        $query = DispenserCompartment::query()->where('code', $code);
        $compartment = ($lock ? $query->lockForUpdate() : $query)->first();
        if ($compartment === null || ! $compartment->is_enabled || $compartment->capacity === null) {
            throw ValidationException::withMessages(['compartment' => 'This compartment is unavailable.']);
        }

        $assigned = $compartment->reward();
        $reward = ($lock ? $assigned->lockForUpdate() : $assigned)->first();
        if ($reward === null || ! $reward->is_active) {
            throw ValidationException::withMessages(['reward' => 'This reward is unavailable.']);
        }

        if ($quantity < 1 || $compartment->availableQuantity() < $quantity) {
            throw ValidationException::withMessages(['quantity' => 'The reward has insufficient available stock.']);
        }

        return $compartment->setRelation('reward', $reward);
    }
}
