<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\InventoryMovementType;
use App\Models\DispenserCompartment;
use App\Models\Reward;
use App\Services\Redemptions;
use App\Services\RewardInventory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CompartmentController extends Controller
{
    public function edit(string $code): View
    {
        $compartment = DispenserCompartment::query()->with('reward')->where('code', $code)->firstOrFail();
        $rewards = Reward::query()->orderBy('name')->orderBy('id')->get(['id', 'name', 'is_active']);

        return view('teacher.rewards.compartment', compact('compartment', 'rewards'));
    }

    public function update(Request $request, string $code, RewardInventory $inventory, Redemptions $redemptions): RedirectResponse
    {
        $input = $request->validate([
            'reward_id' => ['nullable', 'integer', 'min:1', Rule::exists(Reward::class, 'id')],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:'.RewardInventory::MAX_QUANTITY],
            'low_stock_threshold' => ['required', 'integer', 'min:0', 'max:'.RewardInventory::MAX_QUANTITY],
            'is_enabled' => ['required', 'boolean'],
        ]);

        $redemptions->expireDue();
        $inventory->configure(
            $request->user(),
            $code,
            isset($input['reward_id']) ? (int) $input['reward_id'] : null,
            isset($input['capacity']) ? (int) $input['capacity'] : null,
            (int) $input['low_stock_threshold'],
            (bool) $input['is_enabled'],
        );

        return to_route('teacher.rewards.index')->with('status', "Compartment {$code} configuration saved.");
    }

    public function stock(Request $request, string $code): View
    {
        $compartment = DispenserCompartment::query()->with('reward')->where('code', $code)->firstOrFail();
        $type = $request->query('type') === 'adjustment' ? InventoryMovementType::Adjustment : InventoryMovementType::Restock;

        return view('teacher.rewards.stock', compact('compartment', 'type'));
    }

    public function record(Request $request, string $code, RewardInventory $inventory, Redemptions $redemptions): RedirectResponse
    {
        $input = $request->validate([
            'type' => ['required', Rule::in(['restock', 'adjustment'])],
            'quantity_delta' => ['required', 'integer', 'min:-'.RewardInventory::MAX_QUANTITY, 'max:'.RewardInventory::MAX_QUANTITY],
            'reason' => ['nullable', 'required_if:type,adjustment', 'string', 'max:500'],
        ]);

        $redemptions->expireDue();
        $inventory->record($request->user(), $code, InventoryMovementType::from($input['type']), (int) $input['quantity_delta'], $input['reason'] ?? null);

        return to_route('teacher.rewards.index')->with('status', "Stock change recorded for compartment {$code}.");
    }
}
