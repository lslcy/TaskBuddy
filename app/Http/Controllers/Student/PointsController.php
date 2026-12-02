<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\PointTransaction;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PointsController extends Controller
{
    public function __invoke(Request $request): View
    {
        $wallet = $request->user()->pointWallet;
        $history = PointTransaction::query()->where('wallet_id', $wallet?->id);
        $earned = (clone $history)->earned();
        $earnedTotal = (clone $earned)->sum('amount');
        $awardedTasks = $earned->count();
        $transactions = $history->with('assignment.task:id,title,subject')->latest('id')->paginate(12);

        return view('student.points.index', [
            'balance' => $wallet?->balance ?? 0,
            'earnedTotal' => $earnedTotal,
            'awardedTasks' => $awardedTasks,
            'transactions' => $transactions,
        ]);
    }
}
