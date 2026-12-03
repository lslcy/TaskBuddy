<?php

namespace Tests\Feature;

use App\Models\PointTransaction;
use App\Models\PointWallet;
use App\Models\Submission;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\User;
use App\SubmissionStatus;
use App\UserRole;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Tests\TestCase;

class DashboardExperienceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
        $this->withoutVite();
    }

    public function test_teacher_workspace_statistics_are_scoped_to_the_teacher_and_follow_manila_days(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 3)->setTime(17, 30));
        $teacher = User::factory()->create(['role' => UserRole::Teacher]);
        $student = User::factory()->create(['role' => UserRole::Student]);
        $teacher->students()->attach($student);
        $first = Task::factory()->for($teacher, 'teacher')->published()->create(['deadline_at' => now('UTC')->addDay()]);
        $second = Task::factory()->for($teacher, 'teacher')->published()->create(['deadline_at' => now('UTC')->addDays(2)]);
        Task::factory()->for($teacher, 'teacher')->published()->create(['deadline_at' => now('UTC')->subDay()]);
        Task::factory()->for($teacher, 'teacher')->create();
        $unrelated = Task::factory()->published()->create();
        $priorDay = $this->submit($first, $student, ['submitted_at' => now('UTC')->setTime(15, 30)]);
        $currentDay = $this->submit($second, $student, [
            'submitted_at' => now('UTC')->setTime(16, 30),
            'status' => SubmissionStatus::Approved,
        ]);
        $wallet = PointWallet::factory()->for($student, 'student')->create(['balance' => 65]);
        $this->award($currentDay, $wallet, 25);
        $outside = $this->submit($unrelated, $student, ['status' => SubmissionStatus::Approved]);
        $this->award($outside, $wallet, 40);

        $this->actingAs($teacher)->get(route('teacher.dashboard'))->assertOk()
            ->assertViewHas('studentCount', 1)
            ->assertViewHas('taskCount', 4)
            ->assertViewHas('awardedPoints', fn ($points): bool => (int) $points === 25)
            ->assertViewHas('taskStatuses', fn (Collection $counts): bool => (int) $counts['published'] === 3 && (int) $counts['draft'] === 1)
            ->assertViewHas('upcoming', fn (Collection $tasks): bool => $tasks->modelKeys() === [$first->id, $second->id])
            ->assertViewHas('recent', fn (Collection $submissions): bool => $submissions->modelKeys() === [$currentDay->id, $priorDay->id])
            ->assertViewHas('activity', fn (array $series): bool => array_column($series, 'value') === [0, 0, 0, 0, 0, 1, 1]
                && array_column(array_slice($series, -2), 'detail') === ['Dec 3', 'Dec 4']);
    }

    public function test_student_deadlines_and_points_search_are_scoped_to_their_assignments_and_wallet(): void
    {
        $student = User::factory()->create(['role' => UserRole::Student]);
        $other = User::factory()->create(['role' => UserRole::Student]);
        $active = Task::factory()->published()->create(['deadline_at' => now('UTC')->addDay()]);
        TaskAssignment::factory()->for($active)->for($student, 'student')->create();
        $credited = Task::factory()->published()->create(['title' => 'Fraction practice']);
        $earlier = Task::factory()->closed()->create(['subject' => 'Science']);
        $outside = Task::factory()->published()->create(['title' => 'Fraction quiz']);
        $wallet = PointWallet::factory()->for($student, 'student')->create(['balance' => 60]);
        $otherWallet = PointWallet::factory()->for($other, 'student')->create(['balance' => 50]);
        $this->award($this->submit($earlier, $student, ['status' => SubmissionStatus::Approved]), $wallet, 20);
        $creditedAward = $this->award($this->submit($credited, $student, ['status' => SubmissionStatus::Approved]), $wallet, 40);
        $this->award($this->submit($outside, $other, ['status' => SubmissionStatus::Approved]), $otherWallet, 50);

        $this->actingAs($student)->get(route('student.dashboard'))->assertOk()
            ->assertViewHas('taskCount', 3)
            ->assertViewHas('activeCount', 1)
            ->assertViewHas('upcoming', fn (Collection $tasks): bool => $tasks->modelKeys() === [$active->id])
            ->assertViewHas('counts', ['awaiting' => 1, 'pending' => 0, 'approved' => 2, 'revision_required' => 0]);

        $this->get(route('student.points.index', ['search' => 'fraction']))->assertOk()
            ->assertViewHas('earnedTotal', fn ($points): bool => (int) $points === 60)
            ->assertViewHas('awardedTasks', 2)
            ->assertViewHas('activity', fn (array $series): bool => array_column($series, 'value') === [20, 40])
            ->assertViewHas('transactions', fn (LengthAwarePaginator $page): bool => $page->getCollection()->modelKeys() === [$creditedAward->id])
            ->assertSee('Fraction practice')->assertDontSee('Fraction quiz');

        $this->get(route('student.tasks.index', ['status' => 'approved', 'search' => 'fraction']))->assertOk()
            ->assertViewHas('tasks', fn (LengthAwarePaginator $page): bool => $page->getCollection()->modelKeys() === [$credited->id]);

        $this->get(route('student.tasks.index', ['status' => 'pending']))->assertOk()
            ->assertViewHas('tasks', fn (LengthAwarePaginator $page): bool => $page->total() === 0);
    }

    private function submit(Task $task, User $student, array $attributes = []): Submission
    {
        $assignment = TaskAssignment::factory()->for($task)->for($student, 'student')
            ->create(['assigned_at' => now('UTC')->subHours(4)]);

        return Submission::factory()->for($assignment, 'assignment')->create($attributes);
    }

    private function award(Submission $submission, PointWallet $wallet, int $amount): PointTransaction
    {
        return PointTransaction::factory()->for($submission)->for($wallet, 'wallet')->create([
            'amount' => $amount,
            'balance_after' => $wallet->balance,
        ]);
    }
}
