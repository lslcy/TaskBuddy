<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\User;
use App\TaskStatus;
use App\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AcademicTaskTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', DB::getDefaultConnection());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
        $this->withoutVite();
    }

    public function test_teachers_can_save_drafts_and_manila_deadlines_are_stored_as_utc(): void
    {
        $teacher = $this->teacher();
        $student = $this->student($teacher);
        $this->actingAs($teacher)->get(route('teacher.tasks.create'))
            ->assertOk()->assertSee('Assign to')->assertSee($student->name);

        $input = $this->draftInput([
            'deadline_at' => '2032-05-01T02:00',
            'audience' => 'selected',
            'student_ids' => [(string) $student->id],
            'teacher_id' => $this->teacher()->id,
            'status' => TaskStatus::Published->value,
            'published_at' => '2032-04-30 12:00:00',
        ]);
        $response = $this->post(route('teacher.tasks.store'), $input);
        $task = Task::query()->sole();

        $response->assertRedirect(route('teacher.tasks.show', $task));
        $this->assertSame($teacher->id, $task->teacher_id);
        $this->assertSame(TaskStatus::Draft, $task->status);
        $this->assertNull($task->published_at);
        $this->assertSame([$student->id], $task->draft_student_ids);
        $this->assertSame('2032-04-30 18:00:00.000000', $task->getRawOriginal('deadline_at'));
        $this->assertDatabaseCount('task_assignments', 0);
        $this->get(route('teacher.tasks.show', $task))
            ->assertOk()->assertSee('Draft saved.')->assertSee('May 1, 2032 at 2:00 AM')->assertSee('Asia/Manila');
    }

    public function test_teachers_can_edit_drafts_and_restore_their_saved_selection(): void
    {
        $teacher = $this->teacher();
        $student = $this->student($teacher);
        $draft = Task::factory()->for($teacher, 'teacher')->create([
            'deadline_at' => CarbonImmutable::parse('2032-04-30 18:00:00', 'UTC'),
            'draft_student_ids' => [$student->id],
        ]);

        $this->actingAs($teacher)->get(route('teacher.tasks.edit', $draft))
            ->assertOk()
            ->assertSee('2032-05-01T02:00')
            ->assertSee($student->name);
        $this->put(route('teacher.tasks.update', $draft), $this->draftInput([
            'title' => 'Revised task',
            'maximum_points' => 35,
            'minimum_points' => 0,
            'deadline_at' => '2032-05-01T03:30',
        ]))->assertRedirect(route('teacher.tasks.show', $draft));

        $draft->refresh();
        $this->assertSame(TaskStatus::Draft, $draft->status);
        $this->assertSame('Revised task', $draft->title);
        $this->assertSame(35, $draft->maximum_points);
        $this->assertSame(0, $draft->minimum_points);
        $this->assertNull($draft->draft_student_ids);
        $this->assertSame('2032-04-30 19:30:00.000000', $draft->getRawOriginal('deadline_at'));
        $this->assertDatabaseCount('task_assignments', 0);
    }

    public function test_publication_assigns_the_whole_current_roster_once_with_server_timestamps(): void
    {
        $this->travelTo(CarbonImmutable::parse('2030-07-15 01:23:45', 'UTC'));
        $teacher = $this->teacher();
        $first = $this->student($teacher);
        $draft = Task::factory()->for($teacher, 'teacher')->create();
        $second = $this->student($teacher);
        $unrelated = $this->student($this->teacher());

        $this->actingAs($teacher)->post(route('teacher.tasks.publish', $draft), [
            'published_at' => '2031-01-01 00:00:00',
            'assigned_at' => '2031-01-01 00:00:00',
            'student_ids' => [$unrelated->id],
        ])->assertRedirect(route('teacher.tasks.show', $draft));
        $this->assertSame(TaskStatus::Published, $draft->refresh()->status);
        $this->assertSame('2030-07-15 01:23:45.000000', $draft->getRawOriginal('published_at'));
        $this->assertSame([$first->id, $second->id], $draft->assignments()->orderBy('student_id')->pluck('student_id')->all());
        $this->assertSame(['2030-07-15 01:23:45.000000'], $draft->assignments()->toBase()->distinct()->pluck('assigned_at')->all());

        $this->travel(1)->minutes();
        $this->post(route('teacher.tasks.publish', $draft))->assertStatus(409);
        $this->assertDatabaseCount('task_assignments', 2);
        $this->assertSame('2030-07-15 01:23:45.000000', $draft->fresh()->getRawOriginal('published_at'));

        $this->post(route('teacher.students.store'), [
            'name' => 'Joined After Publication',
            'student_number' => '000713',
            'email' => 'late-student@example.test',
            'password' => 'Temporary-Student-713!',
            'password_confirmation' => 'Temporary-Student-713!',
        ])->assertRedirect();
        $newStudent = User::query()->where('email', 'late-student@example.test')->sole();
        $this->assertTrue($teacher->students()->whereKey($newStudent->id)->exists());
        $this->assertDatabaseMissing('task_assignments', ['task_id' => $draft->id, 'student_id' => $newStudent->id]);
    }

    public function test_publication_assigns_only_the_selected_roster_students(): void
    {
        $teacher = $this->teacher();
        $selected = $this->student($teacher);
        $unselected = $this->student($teacher);
        $draft = Task::factory()->for($teacher, 'teacher')->create(['draft_student_ids' => [$selected->id]]);

        $this->actingAs($teacher)->post(route('teacher.tasks.publish', $draft))
            ->assertRedirect(route('teacher.tasks.show', $draft));
        $this->assertSame([$selected->id], $draft->assignments()->pluck('student_id')->all());

        $this->get(route('teacher.tasks.show', $draft))->assertOk()
            ->assertSee('Task published and assignments created.')
            ->assertSee('Assigned students (1)')
            ->assertSee($selected->name)
            ->assertDontSee($unselected->name);
    }

    public function test_selected_students_must_be_unique_current_roster_members_when_saving_and_publishing(): void
    {
        $teacher = $this->teacher();
        $member = $this->student($teacher);
        $outsider = $this->student($this->teacher());
        $selection = ['audience' => 'selected'];

        $this->actingAs($teacher)->from(route('teacher.tasks.create'))
            ->post(route('teacher.tasks.store'), $this->draftInput($selection + ['student_ids' => [$outsider->id]]))
            ->assertSessionHasErrors('student_ids');
        $this->post(route('teacher.tasks.store'), $this->draftInput($selection + ['student_ids' => [$member->id, (string) $member->id]]))
            ->assertSessionHasErrors('student_ids.0');
        $this->assertDatabaseCount('tasks', 0);

        $draft = Task::factory()->for($teacher, 'teacher')->create(['draft_student_ids' => [$member->id]]);
        $this->put(route('teacher.tasks.update', $draft), $this->draftInput($selection + ['student_ids' => [$outsider->id]]))
            ->assertSessionHasErrors('student_ids');
        $teacher->students()->detach($member->id);
        $this->from(route('teacher.tasks.show', $draft))->post(route('teacher.tasks.publish', $draft))
            ->assertRedirect(route('teacher.tasks.show', $draft))
            ->assertSessionHasErrors('student_ids');
        $this->assertSame(TaskStatus::Draft, $draft->fresh()->status);
        $this->assertDatabaseCount('task_assignments', 0);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalidDraftFields(): array
    {
        return [
            'nonpositive maximum' => [['maximum_points' => 0], 'maximum_points'],
            'negative minimum' => [['minimum_points' => -1], 'minimum_points'],
            'minimum above maximum' => [['maximum_points' => 10, 'minimum_points' => 11], 'minimum_points'],
            'maximum outside integer column' => [['maximum_points' => 4294967296], 'maximum_points'],
            'invalid calendar date' => [['deadline_at' => '2032-02-30T10:00'], 'deadline_at'],
            'deadline with unexpected offset' => [['deadline_at' => '2032-02-20T10:00+08:00'], 'deadline_at'],
        ];
    }

    #[DataProvider('invalidDraftFields')]
    public function test_task_drafts_validate_points_and_deadline_format(array $overrides, string $field): void
    {
        $this->actingAs($this->teacher())->from(route('teacher.tasks.create'))
            ->post(route('teacher.tasks.store'), $this->draftInput($overrides))
            ->assertSessionHasErrors($field);
        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_past_deadlines_can_be_saved_as_drafts_but_publication_requires_a_future_deadline(): void
    {
        $teacher = $this->teacher();
        $this->student($teacher);
        foreach ([now()->subMinute(), now()->startOfMinute()] as $deadline) {
            $this->actingAs($teacher)->post(route('teacher.tasks.store'), $this->draftInput([
                'deadline_at' => $deadline->setTimezone(Task::ACADEMIC_TIMEZONE)->format('Y-m-d\TH:i'),
            ]))->assertRedirect();
            $draft = $teacher->tasks()->latest('id')->firstOrFail();
            $this->from(route('teacher.tasks.show', $draft))->post(route('teacher.tasks.publish', $draft))
                ->assertSessionHasErrors('deadline_at');
            $this->assertSame(TaskStatus::Draft, $draft->fresh()->status);
        }
        $this->assertDatabaseCount('task_assignments', 0);
    }

    public function test_a_draft_can_be_saved_without_roster_students_and_cannot_publish_until_it_has_recipients(): void
    {
        $this->actingAs($this->teacher())->post(route('teacher.tasks.store'), $this->draftInput())->assertRedirect();
        $draft = Task::query()->sole();
        $this->from(route('teacher.tasks.show', $draft))->post(route('teacher.tasks.publish', $draft))
            ->assertSessionHasErrors('student_ids');
        $this->assertSame(TaskStatus::Draft, $draft->fresh()->status);
        $this->assertDatabaseCount('task_assignments', 0);
    }

    public function test_the_database_disallows_duplicate_assignments(): void
    {
        $assignment = TaskAssignment::factory()->create();
        $this->expectException(UniqueConstraintViolationException::class);

        TaskAssignment::factory()->create([
            'task_id' => $assignment->task_id,
            'student_id' => $assignment->student_id,
        ]);
    }

    public function test_failed_publication_rolls_back_the_assignments_and_status(): void
    {
        $teacher = $this->teacher();
        $this->student($teacher);
        $draft = Task::factory()->for($teacher, 'teacher')->create();
        DB::unprepared("CREATE TRIGGER reject_publication BEFORE UPDATE ON tasks WHEN NEW.status = 'published' BEGIN SELECT RAISE(ABORT, 'Publication was rejected'); END");

        $this->actingAs($teacher)->post(route('teacher.tasks.publish', $draft))->assertServerError();
        $this->assertSame(TaskStatus::Draft, $draft->refresh()->status);
        $this->assertNull($draft->published_at);
        $this->assertDatabaseCount('task_assignments', 0);
    }

    public function test_teacher_search_filter_and_dashboard_counts_use_only_own_records(): void
    {
        $teacher = $this->teacher();
        $draft = Task::factory()->for($teacher, 'teacher')->create(['title' => 'Geometry worksheet', 'subject' => 'Mathematics']);
        $published = Task::factory()->for($teacher, 'teacher')->published()->create(['title' => 'Number puzzle', 'subject' => 'Mathematics']);
        $closed = Task::factory()->for($teacher, 'teacher')->closed()->create(['title' => 'Reading activity', 'subject' => 'English']);
        TaskAssignment::factory()->for($published)->create();
        $other = Task::factory()->published()->create(['title' => 'Other Mathematics worksheet', 'subject' => 'Mathematics']);
        TaskAssignment::factory()->for($other)->create();

        $this->actingAs($teacher)->get(route('teacher.dashboard'))->assertOk()->assertViewHas('taskCount', 3);
        $this->get(route('teacher.tasks.index', ['search' => 'Mathematics', 'status' => 'published']))
            ->assertOk()->assertViewHas('total', 3)->assertViewHas('assignmentCount', 1)
            ->assertSee($published->title)->assertDontSee($other->title)->assertDontSee($draft->title)->assertDontSee($closed->title);
        $this->get(route('teacher.tasks.index', ['search' => 'Geometry']))->assertSee($draft->title);
        $this->get(route('teacher.tasks.index', ['status' => 'closed']))->assertSee($closed->title)->assertDontSee($draft->title);
        $this->get(route('teacher.tasks.index', ['search' => '%']))->assertSee('No tasks match these filters.');
    }

    public function test_teachers_cannot_view_or_write_another_teachers_task_by_id(): void
    {
        $draft = Task::factory()->create();
        $this->actingAs($this->teacher());

        foreach ([
            ['GET', 'show'], ['GET', 'edit'], ['PUT', 'update'],
            ['POST', 'publish'], ['POST', 'close'], ['DELETE', 'destroy'],
        ] as [$method, $action]) {
            $this->call($method, route('teacher.tasks.'.$action, $draft), $this->draftInput())->assertNotFound();
        }
        $this->assertSame(TaskStatus::Draft, $draft->fresh()->status);
    }

    public function test_published_scoring_and_assignments_remain_fixed_when_closing_a_task(): void
    {
        $teacher = $this->teacher();
        $student = $this->student($teacher);
        $task = Task::factory()->for($teacher, 'teacher')->published()->create();
        $assignment = TaskAssignment::factory()->for($task)->for($student, 'student')->create();
        $scoring = $task->only(['maximum_points', 'minimum_points', 'deadline_at', 'published_at']);

        $this->actingAs($teacher)->get(route('teacher.tasks.edit', $task))->assertStatus(409);
        $this->put(route('teacher.tasks.update', $task), $this->draftInput(['maximum_points' => 1000]))->assertStatus(409);
        $this->delete(route('teacher.tasks.destroy', $task))->assertStatus(409);
        $this->post(route('teacher.tasks.close', $task))->assertRedirect(route('teacher.tasks.show', $task));
        $this->post(route('teacher.tasks.close', $task))->assertStatus(409);
        $this->post(route('teacher.tasks.publish', $task))->assertStatus(409);
        $this->put(route('teacher.tasks.update', $task), $this->draftInput())->assertStatus(409);
        $this->delete(route('teacher.tasks.destroy', $task))->assertStatus(409);

        $this->assertSame(TaskStatus::Closed, $task->refresh()->status);
        $this->assertEquals($scoring, $task->only(array_keys($scoring)));
        $this->assertEquals($assignment->getAttributes(), $assignment->fresh()->getAttributes());
        $this->assertDatabaseCount('task_assignments', 1);
    }

    public function test_only_drafts_can_be_deleted_and_a_draft_cannot_be_closed(): void
    {
        $teacher = $this->teacher();
        $draft = Task::factory()->for($teacher, 'teacher')->create();

        $this->actingAs($teacher)->post(route('teacher.tasks.close', $draft))->assertStatus(409);
        $this->get(route('teacher.tasks.show', $draft))->assertSee('Confirm deletion');
        $this->delete(route('teacher.tasks.destroy', $draft))->assertRedirect(route('teacher.tasks.index'));
        $this->assertModelMissing($draft);
        $this->get(route('teacher.tasks.index'))->assertSee('Draft deleted.')->assertSee('No tasks yet.');
    }

    public function test_students_see_only_their_published_and_closed_tasks_with_escaped_instructions(): void
    {
        $student = $this->student();
        $teacher = $this->teacher();
        $active = Task::factory()->for($teacher, 'teacher')->published()->create([
            'title' => 'Published algebra',
            'subject' => 'Algebra',
            'description' => '<script>alert("instructions")</script>',
        ]);
        $overdue = Task::factory()->published()->create(['title' => 'Overdue writing', 'deadline_at' => now()->subHour()]);
        $closed = Task::factory()->closed()->create(['title' => 'Closed reading']);
        $draft = Task::factory()->create(['title' => 'Private draft']);
        $other = Task::factory()->published()->create(['title' => 'Other student algebra', 'subject' => 'Algebra']);
        foreach ([$active, $overdue, $closed, $draft] as $task) {
            TaskAssignment::factory()->for($task)->for($student, 'student')->create();
        }
        TaskAssignment::factory()->for($other)->create();

        $this->actingAs($student)->get(route('student.dashboard'))->assertOk()->assertViewHas('taskCount', 3);
        $this->get(route('student.tasks.index'))->assertOk()->assertViewHas('total', 3)
            ->assertSee($active->title)->assertSee($overdue->title)->assertSee($closed->title)
            ->assertDontSee($draft->title)->assertDontSee($other->title);
        $this->get(route('student.tasks.index', ['search' => 'Algebra']))
            ->assertSee($active->title)->assertDontSee($overdue->title)->assertDontSee($other->title);
        $this->get(route('student.tasks.show', $active))->assertOk()->assertSee('Active')->assertSee($teacher->name)
            ->assertSee('10 to 50 points')->assertSee($active->description)->assertDontSee($active->description, false)
            ->assertSee('Submit work');
        $this->get(route('student.tasks.show', $overdue))->assertOk()->assertSee('Overdue');
        $this->get(route('student.tasks.show', $closed))->assertOk()->assertSee('Closed');
        $this->get(route('student.tasks.show', $draft))->assertNotFound();
        $this->get(route('student.tasks.show', $other))->assertNotFound();
    }

    public function test_roster_removal_preserves_the_students_assignment_history(): void
    {
        $teacher = $this->teacher();
        $student = $this->student($teacher);
        $task = Task::factory()->for($teacher, 'teacher')->published()->create();
        $assignment = TaskAssignment::factory()->for($task)->for($student, 'student')->create();

        $this->actingAs($teacher)->delete(route('teacher.students.destroy', $student))->assertRedirect();
        $this->assertDatabaseMissing('teacher_student', ['teacher_id' => $teacher->id, 'student_id' => $student->id]);
        $this->assertModelExists($assignment);
        $this->get(route('teacher.tasks.show', $task))->assertSee($student->name);
        $this->actingAs($student)->get(route('student.tasks.show', $task))->assertOk()->assertSee($task->title);
    }

    public function test_task_routes_require_the_correct_role_and_a_permanent_student_password(): void
    {
        $teacherUrl = route('teacher.tasks.index');
        $studentUrl = route('student.tasks.index');
        $this->get($teacherUrl)->assertRedirect(route('login'));
        $this->get($studentUrl)->assertRedirect(route('login'));

        $teacher = $this->teacher();
        $draft = Task::factory()->for($teacher, 'teacher')->create();
        $this->actingAs($teacher)->get($studentUrl)->assertForbidden();
        $student = User::factory()->create(['role' => UserRole::Student, 'must_change_password' => true]);
        $this->actingAs($student)->get($teacherUrl)->assertForbidden();
        $this->post(route('teacher.tasks.publish', $draft))->assertForbidden();
        $this->get($studentUrl)->assertRedirect(route('student.password.edit'));
        $this->get(route('student.tasks.show', $draft))->assertRedirect(route('student.password.edit'));
        $this->actingAs($this->student())->get($studentUrl)->assertOk()->assertSee('No assigned tasks yet.');
    }

    public function test_task_mutations_require_csrf_tokens(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');
        $teacher = $this->teacher();
        $draft = Task::factory()->for($teacher, 'teacher')->create();

        $this->actingAs($teacher)->post(route('teacher.tasks.store'), $this->draftInput())->assertStatus(419);
        $this->post(route('teacher.tasks.publish', $draft))->assertStatus(419);
        $this->assertDatabaseCount('task_assignments', 0);
    }

    private function teacher(): User
    {
        return User::factory()->create(['role' => UserRole::Teacher]);
    }

    private function student(?User $teacher = null): User
    {
        $student = User::factory()->create(['role' => UserRole::Student]);
        $teacher?->students()->attach($student->id);

        return $student;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function draftInput(array $overrides = []): array
    {
        return array_replace([
            'title' => 'Algebra practice',
            'subject' => 'Mathematics',
            'description' => 'Solve the five practice problems.',
            'maximum_points' => 50,
            'minimum_points' => 10,
            'deadline_at' => now(Task::ACADEMIC_TIMEZONE)->addDays(3)->format('Y-m-d\TH:i'),
            'audience' => 'all',
        ], $overrides);
    }
}
