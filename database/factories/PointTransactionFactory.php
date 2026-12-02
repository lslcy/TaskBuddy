<?php

namespace Database\Factories;

use App\Models\PointTransaction;
use App\Models\PointWallet;
use App\Models\Submission;
use App\PointTransactionType;
use App\Services\PointsCalculator;
use App\SubmissionStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PointTransaction> */
class PointTransactionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'submission_id' => Submission::factory()->state(['status' => SubmissionStatus::Approved]),
            'task_assignment_id' => fn (array $attributes) => Submission::query()->findOrFail($attributes['submission_id'])->task_assignment_id,
            'amount' => function (array $attributes): int {
                $submission = Submission::query()->findOrFail($attributes['submission_id']);

                return app(PointsCalculator::class)->calculate($submission->assignment, $submission)->amount;
            },
            'wallet_id' => fn (array $attributes) => PointWallet::factory()->for(
                Submission::query()->findOrFail($attributes['submission_id'])->assignment->student,
                'student',
            )->create(['balance' => $attributes['amount']])->id,
            'type' => PointTransactionType::Earned,
            'balance_after' => fn (array $attributes): int => $attributes['amount'],
            'description' => 'Academic task award',
            'scoring' => function (array $attributes): array {
                $submission = Submission::query()->findOrFail($attributes['submission_id']);

                return app(PointsCalculator::class)->calculate($submission->assignment, $submission)->scoring;
            },
        ];
    }
}
