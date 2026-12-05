<?php

namespace App\Services;

use App\Models\PointTransaction;
use App\Models\PointWallet;
use App\Models\Redemption;
use App\Models\Submission;
use App\Models\TaskAssignment;
use App\PointTransactionType;
use App\SubmissionStatus;
use DomainException;
use Illuminate\Support\Facades\DB;
use LogicException;
use OverflowException;

class PointLedger
{
    public function __construct(private PointsCalculator $calculator) {}

    /** The caller must hold locks on the assignment and its approved attempt. */
    public function awardAcademic(TaskAssignment $assignment, Submission $submission): PointTransaction
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Academic awards must be written inside the approval transaction.');
        }
        if ($submission->task_assignment_id !== $assignment->getKey() || $submission->status !== SubmissionStatus::Approved) {
            throw new DomainException('Only an approved attempt for this assignment can earn points.');
        }

        $existing = PointTransaction::query()->where('task_assignment_id', $assignment->getKey())->first();
        if ($existing !== null) {
            if ($existing->submission_id !== $submission->getKey()) {
                throw new DomainException('A different attempt already earned points for this assignment.');
            }

            return $existing;
        }

        $wallets = PointWallet::query()->where('student_id', $assignment->student_id);
        if (! $wallets->exists()) {
            $now = now('UTC');
            DB::table('point_wallets')->insertOrIgnore([
                'student_id' => $assignment->student_id,
                'balance' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        $wallet = $wallets->lockForUpdate()->firstOrFail();
        $calculation = $this->calculator->calculate($assignment, $submission);
        $balance = filter_var($wallet->getRawOriginal('balance'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

        if ($balance === false || $balance > PHP_INT_MAX - $calculation->amount) {
            throw new OverflowException('This award would exceed the supported wallet balance.');
        }

        $transaction = new PointTransaction;
        $transaction->wallet()->associate($wallet);
        $transaction->assignment()->associate($assignment);
        $transaction->submission()->associate($submission);
        $transaction->type = PointTransactionType::Earned;
        $transaction->amount = $calculation->amount;
        $transaction->balance_after = $balance + $calculation->amount;
        $transaction->description = 'Academic task award';
        $transaction->scoring = $calculation->scoring;
        $transaction->created_at = now('UTC');
        $transaction->saveOrFail();

        $wallet->balance = $transaction->balance_after;
        $wallet->saveOrFail();

        return $transaction;
    }

    /** The caller holds the wallet and redemption locks inside the settlement transaction. */
    public function debitRedemption(PointWallet $wallet, Redemption $redemption): PointTransaction
    {
        if (DB::transactionLevel() === 0 || $wallet->id !== $redemption->wallet_id
            || $wallet->reserved_points < $redemption->points_cost || $wallet->balance < $redemption->points_cost) {
            throw new LogicException('The locked wallet does not contain the redemption hold.');
        }

        $wallet->reserved_points -= $redemption->points_cost;
        $wallet->balance -= $redemption->points_cost;
        $wallet->saveOrFail();

        $entry = new PointTransaction;
        $entry->wallet()->associate($wallet);
        $entry->redemption()->associate($redemption);
        $entry->type = PointTransactionType::Redeemed;
        $entry->amount = $redemption->points_cost;
        $entry->balance_after = $wallet->balance;
        $entry->description = 'Reward redemption';
        $entry->created_at = now('UTC');
        $entry->saveOrFail();

        return $entry;
    }
}
