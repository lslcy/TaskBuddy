<?php

namespace Database\Factories;

use App\Models\Task;
use App\Models\User;
use App\TaskStatus;
use App\UserRole;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Task> */
class TaskFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'teacher_id' => User::factory()->state(['role' => UserRole::Teacher]),
            'title' => fake()->sentence(4),
            'subject' => fake()->word(),
            'description' => fake()->paragraph(),
            'maximum_points' => 50,
            'minimum_points' => 10,
            'deadline_at' => now('UTC')->addDays(3),
            'status' => TaskStatus::Draft,
        ];
    }

    public function published(): static
    {
        return $this->state(fn (): array => [
            'status' => TaskStatus::Published,
            'published_at' => now('UTC'),
        ]);
    }

    public function closed(): static
    {
        return $this->published()->state(['status' => TaskStatus::Closed]);
    }
}
