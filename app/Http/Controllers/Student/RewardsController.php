<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\RfidCardStatus;
use App\Services\RewardAvailability;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class RewardsController extends Controller
{
    public function __invoke(Request $request, RewardAvailability $availability): View
    {
        $student = $request->user();
        $balance = $student->pointWallet?->balance ?? 0;
        $cardStatus = $student->activeRfidCard()->exists() ? RfidCardStatus::Active : null;
        $hasPendingCard = $student->rfidCards()->where('status', RfidCardStatus::Pending)->exists();

        $search = $request->query('search');
        $search = is_string($search) ? Str::limit(trim($search), 120, '') : '';
        $filter = $request->query('availability');
        $filter = in_array($filter, ['in-stock', 'out-of-stock', 'affordable'], true) ? $filter : null;

        $query = $availability->listings()
            ->when($search !== '', fn (Builder $compartment) => $compartment->whereHas('reward', fn (Builder $reward) => $reward->search($search)));
        match ($filter) {
            'in-stock' => $query->where('stock_quantity', '>', 0),
            'out-of-stock' => $query->where('stock_quantity', 0),
            'affordable' => $query->where('stock_quantity', '>', 0)
                ->whereHas('reward', fn (Builder $reward) => $reward->where('points_cost', '<=', $balance)),
            default => null,
        };

        $listings = $query->orderBy('code')->get();

        return view('student.rewards.index', compact('listings', 'balance', 'cardStatus', 'hasPendingCard', 'search', 'filter'));
    }
}
