<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Redemption;
use App\Models\User;
use App\RedemptionStatus as Status;
use App\Services\Redemptions;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class RedemptionController extends Controller
{
    public function index(Request $request, Redemptions $redemptions): View
    {
        $redemptions->expireDue();
        $scope = $this->visibleTo($request->user());
        $counts = (clone $scope)->selectRaw('status, count(*) as total')->groupBy('status')->toBase()->pluck('total', 'status');
        $spent = (clone $scope)->where('status', Status::Completed)->sum('points_cost');
        $recent = (clone $scope)->whereNotNull('dispensing_started_at')->with('student:id,name')
            ->latest('dispensing_started_at')->limit(4)->get();

        $status = $request->query('status');
        $status = is_string($status) ? Status::tryFrom($status) : null;
        $search = $request->query('search');
        $search = is_string($search) ? Str::limit(trim($search), 120, '') : '';

        if ($search !== '') {
            $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $scope->where(fn (Builder $query) => $query->whereRaw("reward_name_snapshot LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("reference LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereHas('student', fn (Builder $student) => $student->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])));
        }

        $history = $scope->when($status, fn (Builder $query) => $query->where('status', $status))
            ->with('student:id,name')->latest('id')->paginate(12)->appends(['search' => $search, 'status' => $status?->value]);

        return view('teacher.redemptions.index', compact('counts', 'spent', 'recent', 'history', 'status', 'search'));
    }

    public function show(Request $request, string $reference, Redemptions $redemptions): View
    {
        $redemption = $this->visibleTo($request->user())->where('reference', $reference)->firstOrFail();
        $redemptions->expireDue($redemption->student_id);
        $redemption->refresh()->load('student:id,name', 'events.actor:id,name');

        return view('teacher.redemptions.show', compact('redemption'));
    }

    public function reconcile(Request $request, string $reference, Redemptions $redemptions): RedirectResponse
    {
        $input = $request->validate([
            'outcome' => ['required', 'in:delivered,not_delivered'],
            'reason' => ['required', 'string', 'max:500'],
            'confirmed' => ['accepted'],
        ]);
        $redemptions->reconcile($request->user(), $reference, $input['outcome'] === 'delivered', $input['reason']);

        return to_route('teacher.redemptions.show', $reference)->with('status', 'Physical outcome recorded.');
    }

    /** @return Builder<Redemption> */
    private function visibleTo(User $teacher): Builder
    {
        return Redemption::query()->when($teacher->cannot('manage-inventory'), fn (Builder $query) => $query
            ->whereIn('student_id', $teacher->students()->select('users.id')));
    }
}
