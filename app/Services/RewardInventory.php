<?php

namespace App\Services;

use App\InventoryMovementType;
use App\Models\DispenserCompartment;
use App\Models\InventoryMovement;
use App\Models\Redemption;
use App\Models\Reward;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use LogicException;

final class RewardInventory
{
    public const MAX_QUANTITY = 2147483647;

    public function configure(User $actor, string $code, ?int $rewardId, ?int $capacity, int $threshold, bool $enabled): DispenserCompartment
    {
        Gate::forUser($actor)->authorize('manage-inventory');

        return DB::transaction(function () use ($actor, $code, $rewardId, $capacity, $threshold, $enabled): DispenserCompartment {
            $compartment = $this->lockCompartment($code);
            $stock = $compartment->stock_quantity;

            if ($compartment->reserved_quantity > 0 && (! $enabled || $compartment->reward_id !== $rewardId)) {
                throw ValidationException::withMessages(['is_enabled' => 'Resolve outstanding redemptions before disabling or reassigning this compartment.']);
            }

            if ($stock > 0 && $compartment->reward_id !== $rewardId) {
                throw ValidationException::withMessages(['reward_id' => 'Reconcile recorded stock to zero before changing the assigned reward.']);
            }
            if (($capacity === null && $stock > 0) || ($capacity !== null && ($capacity < max(1, $stock) || $capacity > self::MAX_QUANTITY))) {
                throw ValidationException::withMessages(['capacity' => 'Capacity must be positive and at least the current stock.']);
            }
            if ($threshold < 0 || $threshold > ($capacity ?? 0)) {
                throw ValidationException::withMessages(['low_stock_threshold' => 'The low-stock threshold must be between zero and the configured capacity.']);
            }
            if ($enabled && ($rewardId === null || $capacity === null)) {
                throw ValidationException::withMessages(['is_enabled' => 'Assign a reward and set a capacity before enabling the compartment.']);
            }

            $reward = $rewardId === null ? null : Reward::query()->whereKey($rewardId)->lockForUpdate()->first();
            if ($rewardId !== null && $reward === null) {
                throw ValidationException::withMessages(['reward_id' => 'Choose an existing reward.']);
            }

            $before = $this->configuration($compartment);
            $previousRewardName = $compartment->reward_id === $rewardId ? $reward?->name : $compartment->reward?->name;
            $compartment->reward()->associate($reward);
            $compartment->capacity = $capacity;
            $compartment->low_stock_threshold = $threshold;
            $compartment->is_enabled = $enabled;
            $after = $this->configuration($compartment);
            if ($before !== $after) {
                $compartment->saveOrFail();
                $compartment->movements()->create([
                    'reward_id' => $rewardId,
                    'actor_id' => $actor->id,
                    'type' => InventoryMovementType::Configuration,
                    'quantity_delta' => 0,
                    'stock_before' => $stock,
                    'stock_after' => $stock,
                    'reason' => 'Compartment configuration updated.',
                    'metadata' => [
                        'before' => $before,
                        'after' => $after,
                        'previous_reward_name' => $previousRewardName,
                        'reward_name' => $reward?->name,
                    ],
                ]);
            }

            return $compartment;
        }, 3);
    }

    public function record(User $actor, string $code, InventoryMovementType $type, int $delta, ?string $reason): InventoryMovement
    {
        Gate::forUser($actor)->authorize('manage-inventory');

        $reason = trim($reason ?? '');
        if (! in_array($type, [InventoryMovementType::Restock, InventoryMovementType::Adjustment], true)
            || $delta === 0 || abs($delta) > self::MAX_QUANTITY
            || ($type === InventoryMovementType::Restock && $delta < 0)) {
            throw ValidationException::withMessages(['quantity_delta' => 'Enter a positive restock or a nonzero stock correction.']);
        }
        if ($type === InventoryMovementType::Adjustment && $reason === '') {
            throw ValidationException::withMessages(['reason' => 'Enter a reason for the stock correction.']);
        }

        return DB::transaction(function () use ($actor, $code, $type, $delta, $reason): InventoryMovement {
            $compartment = $this->lockCompartment($code);
            $reward = $compartment->reward()->lockForUpdate()->first();
            if ($reward === null || $compartment->capacity === null) {
                throw ValidationException::withMessages(['quantity_delta' => 'Assign a reward and configure a capacity before recording stock.']);
            }

            $before = $compartment->stock_quantity;
            $after = $before + $delta;
            if ($after < 0 || $after > $compartment->capacity) {
                throw ValidationException::withMessages(['quantity_delta' => 'Recorded stock must stay between zero and the compartment capacity.']);
            }
            if ($after < $compartment->reserved_quantity) {
                throw ValidationException::withMessages(['quantity_delta' => 'Recorded stock cannot be reduced below the quantity held for redemptions.']);
            }

            $compartment->stock_quantity = $after;
            $compartment->saveOrFail();

            return $compartment->movements()->create([
                'reward_id' => $reward->id,
                'actor_id' => $actor->id,
                'type' => $type,
                'quantity_delta' => $delta,
                'stock_before' => $before,
                'stock_after' => $after,
                'reason' => $reason !== '' ? $reason : 'Restocked',
                'metadata' => ['reward_name' => $reward->name, 'capacity' => $compartment->capacity],
            ]);
        }, 3);
    }

    /** The caller holds the compartment and redemption locks inside the settlement transaction. */
    public function dispenseReserved(DispenserCompartment $compartment, Redemption $redemption, ?User $actor): InventoryMovement
    {
        if (DB::transactionLevel() === 0 || $compartment->id !== $redemption->compartment_id
            || $compartment->reward_id !== $redemption->reward_id || $compartment->reserved_quantity < 1) {
            throw new LogicException('The locked compartment does not contain the redemption hold.');
        }

        $before = $compartment->stock_quantity;
        $compartment->stock_quantity--;
        $compartment->reserved_quantity--;
        $compartment->saveOrFail();

        return $compartment->movements()->create([
            'redemption_id' => $redemption->id,
            'reward_id' => $redemption->reward_id,
            'actor_id' => $actor?->id ?? $redemption->student_id,
            'type' => InventoryMovementType::Redemption,
            'quantity_delta' => -1,
            'stock_before' => $before,
            'stock_after' => $compartment->stock_quantity,
            'reason' => 'Confirmed reward delivery.',
            'metadata' => ['reward_name' => $redemption->reward_name_snapshot, 'system' => $actor === null],
        ]);
    }

    private function lockCompartment(string $code): DispenserCompartment
    {
        return DispenserCompartment::query()->where('code', $code)->lockForUpdate()->firstOrFail();
    }

    /** @return array{reward_id: int|null, capacity: int|null, low_stock_threshold: int, is_enabled: bool} */
    private function configuration(DispenserCompartment $compartment): array
    {
        return $compartment->only(['reward_id', 'capacity', 'low_stock_threshold', 'is_enabled']);
    }
}
