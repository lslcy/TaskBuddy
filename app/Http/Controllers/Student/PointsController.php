<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\PointTransaction;
use App\Models\Task;
use App\PointTransactionType;
use App\Services\Redemptions;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PointsController extends Controller
{
    public function __invoke(Request $request, Redemptions $redemptions): View
    {
        $redemptions->expireDue($request->user()->id);
        $wallet = $request->user()->pointWallet()->first();
        $history = PointTransaction::query()->where('wallet_id', $wallet?->id);
        $earned = (clone $history)->earned();
        $earnedTotal = (clone $earned)->sum('amount');
        $redeemedTotal = (clone $history)->where('type', PointTransactionType::Redeemed)->sum('amount');
        $awardedTasks = $earned->count();
        $activity = (clone $earned)->latest('id')->limit(7)->get(['id', 'amount', 'created_at'])
            ->reverse()->values()->map(fn (PointTransaction $award): array => [
                'label' => $award->created_at->setTimezone(Task::ACADEMIC_TIMEZONE)->format('M j'),
                'detail' => $award->created_at->setTimezone(Task::ACADEMIC_TIMEZONE)->format('M j, g:i A'),
                'value' => $award->amount,
            ])->all();
        $search = $request->query('search');
        $search = is_string($search) ? Str::limit(trim($search), 255, '') : '';
        if ($search !== '') {
            $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $history->where(fn (Builder $entry) => $entry->whereHas('assignment.task', fn (Builder $task) => $task->search($search))
                ->orWhereHas('redemption', fn (Builder $redemption) => $redemption->whereRaw("reward_name_snapshot LIKE ? ESCAPE '!'", [$pattern])));
        }
        $transactions = $history->with(['assignment.task:id,title,subject', 'redemption:id,reference,reward_name_snapshot'])
            ->latest('id')->paginate(12)->appends(['search' => $search]);

        return view('student.points.index', [
            'balance' => $wallet?->availableBalance() ?? 0,
            'wallet' => $wallet,
            'earnedTotal' => $earnedTotal,
            'redeemedTotal' => $redeemedTotal,
            'awardedTasks' => $awardedTasks,
            'transactions' => $transactions,
            'activity' => $activity,
            'search' => $search,
        ]);
    }
}
