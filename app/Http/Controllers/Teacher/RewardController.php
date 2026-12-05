<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\InventoryMovementType;
use App\Models\DispenserCompartment;
use App\Models\InventoryMovement;
use App\Models\Redemption;
use App\Models\Reward;
use App\Services\Redemptions;
use App\Services\RewardImages;
use App\Services\RewardInventory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class RewardController extends Controller
{
    public function index(Request $request, Redemptions $redemptions): View
    {
        $redemptions->expireDue();
        $compartments = DispenserCompartment::query()->with('reward')->orderBy('code')->get();
        $enabled = $compartments->where('is_enabled', true);
        $stats = [
            'rewards' => Reward::query()->count(),
            'stock' => $compartments->sum('stock_quantity'),
            'enabled' => $enabled->count(),
            'low' => $enabled->filter(fn (DispenserCompartment $compartment) => $compartment->isLowStock())->count(),
            'empty' => $enabled->where('stock_quantity', 0)->count(),
        ];

        $search = $request->query('search');
        $search = is_string($search) ? Str::limit(trim($search), 120, '') : '';
        $status = $request->query('status');
        $status = in_array($status, ['active', 'inactive'], true) ? $status : null;
        $rewards = Reward::query()->search($search)
            ->when($status, fn (Builder $reward) => $reward->where('is_active', $status === 'active'))
            ->withCount('compartments')->orderBy('name')->orderBy('id')->paginate(8)
            ->appends(['search' => $search, 'status' => $status]);
        $recent = InventoryMovement::query()->with($this->historyRelations())->latest('id')->limit(4)->get();

        return view('teacher.rewards.index', compact('compartments', 'stats', 'rewards', 'search', 'status', 'recent'));
    }

    public function create(): View
    {
        return view('teacher.rewards.form', ['reward' => null]);
    }

    public function edit(Reward $reward): View
    {
        return view('teacher.rewards.form', compact('reward'));
    }

    public function store(Request $request, RewardImages $images): RedirectResponse
    {
        $this->save($request, $images);

        return to_route('teacher.rewards.index')->with('status', 'Reward created.');
    }

    public function update(Request $request, Reward $reward, RewardImages $images, Redemptions $redemptions): RedirectResponse
    {
        $redemptions->expireDue();
        $this->save($request, $images, $reward);

        return to_route('teacher.rewards.index')->with('status', 'Reward details updated.');
    }

    public function history(Request $request): View
    {
        $filter = $request->query('type');
        $type = is_string($filter) ? InventoryMovementType::tryFrom($filter) : null;
        $code = $request->query('compartment');
        $code = in_array($code, DispenserCompartment::CODES, true) ? $code : null;

        $movements = InventoryMovement::query()->with($this->historyRelations())
            ->when($type, fn (Builder $movement) => $movement->where('type', $type))
            ->when($code, fn (Builder $movement) => $movement
                ->whereHas('compartment', fn (Builder $compartment) => $compartment->where('code', $code)))
            ->latest('id')->paginate(12)->appends(['type' => $type?->value, 'compartment' => $code]);

        return view('teacher.rewards.history', compact('movements', 'type', 'code'));
    }

    private function save(Request $request, RewardImages $images, ?Reward $reward = null): void
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:2000'],
            'points_cost' => ['required', 'integer', 'min:1', 'max:'.RewardInventory::MAX_QUANTITY],
            'is_active' => ['required', 'boolean'],
            'image' => [
                'bail', 'nullable', 'file', 'max:5120', 'extensions:jpeg,jpg,png,webp',
                'mimes:jpeg,jpg,png,webp', 'image',
                Rule::dimensions()->minWidth(1)->minHeight(1)->maxWidth(4096)->maxHeight(4096),
            ],
        ]);

        $newImage = isset($input['image']) ? $images->store($input['image']) : null;
        unset($input['image']);

        try {
            $previousImage = DB::transaction(function () use ($request, $reward, $input, $newImage): ?string {
                $saved = $reward === null ? new Reward : Reward::query()->lockForUpdate()->findOrFail($reward->id);
                if ($saved->is_active && ! $input['is_active'] && Redemption::query()->where('reward_id', $saved->id)->holding()->exists()) {
                    throw ValidationException::withMessages(['is_active' => 'Resolve outstanding redemptions before deactivating this reward.']);
                }
                $saved->fill($input);
                if ($reward === null) {
                    $saved->creator()->associate($request->user());
                }

                $previous = $saved->image_path;
                if ($newImage !== null) {
                    $saved->image_path = $newImage;
                }
                $saved->saveOrFail();

                return $previous;
            }, 3);
        } catch (Throwable $exception) {
            $images->delete($newImage);
            throw $exception;
        }

        if ($newImage !== null) {
            $images->delete($previousImage);
        }
    }

    /** @return list<string> */
    private function historyRelations(): array
    {
        return ['compartment:id,code', 'reward:id,name', 'actor:id,name'];
    }
}
