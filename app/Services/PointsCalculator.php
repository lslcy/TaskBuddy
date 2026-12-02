<?php

namespace App\Services;

use App\Models\Submission;
use App\Models\TaskAssignment;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use DateTimeInterface;
use DomainException;

class PointsCalculator
{
    public function calculate(TaskAssignment $assignment, Submission $submission): PointCalculation
    {
        $task = $assignment->task;
        $minimum = $task->minimum_points;
        $maximum = $task->maximum_points;

        if ($maximum < 1 || $maximum > 4294967295 || $minimum < 0 || $minimum > $maximum) {
            throw new DomainException('The task has an invalid point range.');
        }

        $allowed = $this->microsecondsBetween($assignment->assigned_at, $task->deadline_at);
        if ($allowed <= 0) {
            throw new DomainException('The task deadline must be later than its assignment time.');
        }

        $elapsed = $this->microsecondsBetween($assignment->assigned_at, $submission->submitted_at);
        $remaining = $allowed - min($allowed, max(0, $elapsed));
        $bonus = BigInteger::of($maximum - $minimum)->multipliedBy($remaining)
            ->dividedBy($allowed, RoundingMode::HalfUp)->toInt();
        $amount = min($maximum, max($minimum, $minimum + $bonus));

        return new PointCalculation($amount, [
            'method' => 'linear_half_up_v1',
            'minimum_points' => $minimum,
            'maximum_points' => $maximum,
            'assigned_at' => $assignment->assigned_at->toISOString(),
            'deadline_at' => $task->deadline_at->toISOString(),
            'submitted_at' => $submission->submitted_at->toISOString(),
            'allowed_microseconds' => $allowed,
            'elapsed_microseconds' => $elapsed,
        ]);
    }

    private function microsecondsBetween(DateTimeInterface $start, DateTimeInterface $end): int
    {
        $difference = ($end->getTimestamp() - $start->getTimestamp()) * 1_000_000
            + (int) $end->format('u') - (int) $start->format('u');

        if (! is_int($difference)) {
            throw new DomainException('The scoring timestamps are outside the supported range.');
        }

        return $difference;
    }
}
