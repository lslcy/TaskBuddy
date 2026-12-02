<?php

namespace App\Services;

final readonly class PointCalculation
{
    /** @param array{method: string, minimum_points: int, maximum_points: int, assigned_at: string, deadline_at: string, submitted_at: string, allowed_microseconds: int, elapsed_microseconds: int} $scoring */
    public function __construct(public int $amount, public array $scoring) {}
}
