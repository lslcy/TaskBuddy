<?php

namespace Database\Factories;

use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\User;
use App\UserRole;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TaskAssignment> */
class TaskAssignmentFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'task_id' => Task::factory()->published(),
            'student_id' => User::factory()->state(['role' => UserRole::Student]),
            'assigned_at' => now('UTC'),
        ];
    }
}
