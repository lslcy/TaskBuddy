<?php

namespace App\Console\Commands;

use App\Models\PointTransaction;
use App\Models\Submission;
use App\Models\TaskAssignment;
use App\Services\PointLedger;
use App\Services\PointsCalculator;
use App\SubmissionStatus;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use OverflowException;

class BackfillAcademicPoints extends Command
{
    protected $signature = 'points:backfill {--dry-run : Inspect historical awards without making changes} {--apply : Explicitly credit eligible historical awards}';

    protected $description = 'Preview or credit historical approved submissions that have no point award.';

    public function handle(PointsCalculator $calculator, PointLedger $ledger): int
    {
        $apply = $this->option('apply');
        if ($apply && $this->option('dry-run')) {
            $this->error('Choose either --apply or --dry-run.');

            return self::INVALID;
        }

        $this->info($apply ? 'Applying historical awards.' : 'Dry run. No points will be credited.');
        $eligible = 0;
        $problemCount = 0;

        $attempts = Submission::query()->where('status', SubmissionStatus::Approved)
            ->whereDoesntHave('pointTransaction')
            ->with(['assignment.task', 'assignment.latestSubmission'])->lazyById(200);

        foreach ($attempts as $submission) {
            try {
                $amount = $apply
                    ? $this->credit($submission, $ledger)
                    : $this->preview($submission, $calculator);
                if ($amount !== null) {
                    $this->line("Submission {$submission->id}: {$amount} points");
                    $eligible++;
                }
            } catch (DomainException|OverflowException $exception) {
                $this->warn("Submission {$submission->id}: {$exception->getMessage()}");
                $problemCount++;
            }
        }

        $this->info($apply ? "Credited {$eligible} historical awards." : "Eligible historical awards: {$eligible}.");

        return $problemCount === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function preview(Submission $submission, PointsCalculator $calculator): int
    {
        $assignment = $submission->assignment;
        $this->verifyAttempt($assignment, $submission, $assignment->latestSubmission);

        return $calculator->calculate($assignment, $submission)->amount;
    }

    private function credit(Submission $submission, PointLedger $ledger): ?int
    {
        return DB::transaction(function () use ($submission, $ledger): ?int {
            $assignment = TaskAssignment::query()->lockForUpdate()->findOrFail($submission->task_assignment_id);
            $latest = $assignment->submissions()->orderByDesc('attempt_number')->lockForUpdate()->first();
            if ($latest?->is($submission) && $latest->status === SubmissionStatus::Approved
                && PointTransaction::query()->where('submission_id', $latest->id)->exists()) {
                return null;
            }

            $this->verifyAttempt($assignment, $submission, $latest);

            return $ledger->awardAcademic($assignment, $latest)->amount;
        }, attempts: 3);
    }

    private function verifyAttempt(TaskAssignment $assignment, Submission $submission, ?Submission $latest): void
    {
        if (! $latest?->is($submission) || $latest->status !== SubmissionStatus::Approved
            || $assignment->submissions()->where('status', SubmissionStatus::Approved)->count() !== 1
            || PointTransaction::query()->where('task_assignment_id', $assignment->id)->exists()) {
            throw new DomainException('The assignment does not have exactly one current, uncredited approved attempt.');
        }
    }
}
