<?php

namespace Database\Factories;

use App\Models\Submission;
use App\Models\TaskAssignment;
use App\SubmissionStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Submission> */
class SubmissionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'task_assignment_id' => TaskAssignment::factory(),
            'attempt_number' => 1,
            'answer_text' => fake()->paragraph(),
            'submitted_at' => now('UTC'),
            'status' => SubmissionStatus::Pending,
        ];
    }
}
