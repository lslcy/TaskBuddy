<?php

namespace Tests\Unit;

use App\Models\Submission;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Services\PointCalculation;
use App\Services\PointsCalculator;
use Carbon\CarbonImmutable;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PointsCalculatorTest extends TestCase
{
    /** @return array<string, array{int, int, int, int, int}> */
    public static function scoringCases(): array
    {
        return [
            'before assignment clamps to maximum' => [10, 50, 100_000_000, -1, 50],
            'immediate submission' => [10, 50, 100_000_000, 0, 50],
            'submission at deadline' => [10, 50, 100_000_000, 100_000_000, 10],
            'after deadline clamps to minimum' => [10, 50, 100_000_000, 120_000_000, 10],
            'intermediate submission' => [10, 50, 100_000_000, 25_000_000, 40],
            'exact half rounds up' => [2, 7, 2, 1, 5],
            'just below half rounds down' => [0, 1, 2_000_000, 1_000_001, 0],
            'just above half rounds up' => [0, 1, 2_000_000, 999_999, 1],
            'fixed point reward' => [17, 17, 100_000_000, 80_000_000, 17],
            'large product remains exact' => [0, 4294967295, 2_000_000_000_000, 1_000_000_000_000, 2147483648],
        ];
    }

    #[DataProvider('scoringCases')]
    public function test_scoring_is_exact_at_microsecond_precision(int $minimum, int $maximum, int $allowed, int $elapsed, int $expected): void
    {
        $score = $this->calculate($minimum, $maximum, $allowed, $elapsed);

        $this->assertSame($expected, $score->amount);
        $this->assertSame($allowed, $score->scoring['allowed_microseconds']);
        $this->assertSame($elapsed, $score->scoring['elapsed_microseconds']);
    }

    /** @return array<string, array{int, int, int}> */
    public static function invalidCases(): array
    {
        return [
            'negative minimum' => [-1, 5, 10],
            'zero maximum' => [0, 0, 10],
            'inverted point range' => [5, 4, 10],
            'above schema point limit' => [0, 4294967296, 10],
            'zero window' => [5, 5, 0],
            'negative window' => [0, 5, -1],
        ];
    }

    #[DataProvider('invalidCases')]
    public function test_invalid_configurations_are_rejected(int $minimum, int $maximum, int $allowed): void
    {
        $this->expectException(DomainException::class);
        $this->calculate($minimum, $maximum, $allowed, 0);
    }

    private function calculate(int $minimum, int $maximum, int $allowed, int $elapsed): PointCalculation
    {
        $assigned = CarbonImmutable::parse('2035-02-03 04:05:06.123456', 'UTC');
        $task = new Task([
            'minimum_points' => $minimum,
            'maximum_points' => $maximum,
            'deadline_at' => $assigned->modify("{$allowed} microseconds"),
        ]);
        $assignment = new TaskAssignment;
        $assignment->assigned_at = $assigned;
        $assignment->setRelation('task', $task);
        $submission = new Submission;
        $submission->submitted_at = $assigned->modify("{$elapsed} microseconds");

        return app(PointsCalculator::class)->calculate($assignment, $submission);
    }
}
