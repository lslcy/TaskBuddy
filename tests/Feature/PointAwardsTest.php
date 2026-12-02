<?php

namespace Tests\Feature;

use App\Models\PointTransaction;
use App\Models\PointWallet;
use App\Models\Submission;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\User;
use App\PointTransactionType;
use App\SubmissionStatus;
use App\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class PointAwardsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', DB::getDefaultConnection());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
        $this->withoutVite();
    }

    public function test_wallet_migration_creates_one_zero_balance_wallet_per_existing_student(): void
    {
        $teacher = $this->teacher();
        $student = $this->student();
        $existing = $this->student();
        PointWallet::factory()->for($existing, 'student')->create(['balance' => 7]);
        $migration = require database_path('migrations/2026_12_02_221517_create_wallets_for_existing_students.php');

        $migration->up();
        $migration->up();

        $this->assertSame(0, $student->pointWallet()->sole()->balance);
        $this->assertSame(7, $existing->pointWallet()->sole()->balance);
        $this->assertDatabaseMissing('point_wallets', ['student_id' => $teacher->id]);
        $this->assertDatabaseCount('point_wallets', 2);
        $this->assertDatabaseCount('point_transactions', 0);
    }

    public function test_student_registration_creates_a_wallet_in_its_transaction(): void
    {
        $teacher = $this->teacher();
        $input = [
            'name' => 'New wallet student',
            'student_number' => '000491',
            'email' => 'wallet-student@example.test',
            'password' => 'Temporary-Password!',
            'password_confirmation' => 'Temporary-Password!',
        ];
        $this->actingAs($teacher)->post(route('teacher.students.store'), $input)->assertRedirect();
        $student = User::query()->where('email', $input['email'])->sole();
        $this->assertSame(0, $student->pointWallet()->sole()->balance);

        DB::unprepared("CREATE TRIGGER fail_wallet BEFORE INSERT ON point_wallets BEGIN SELECT RAISE(ABORT, 'Wallet was rejected'); END");
        $this->post(route('teacher.students.store'), array_replace($input, [
            'email' => 'rolled-back-wallet@example.test', 'student_number' => '000492',
        ]))->assertServerError();
        $this->assertDatabaseMissing('users', ['email' => 'rolled-back-wallet@example.test']);
        $this->assertDatabaseMissing('student_profiles', ['student_number' => '000492']);
        $this->assertDatabaseCount('teacher_student', 1);
        $this->assertDatabaseCount('point_wallets', 1);
    }

    public function test_approval_uses_the_submission_time_and_records_an_auditable_award(): void
    {
        $student = $this->student();
        $teacher = $this->teacher();
        $submission = $this->attempt($teacher, $student, elapsed: 25_250_000);
        $this->travelTo(CarbonImmutable::parse('2038-02-03 12:00:00', 'UTC'));
        $this->actingAs($teacher)->get(route('teacher.approvals.show', $submission))->assertOk()
            ->assertSee('Potential award: 40 points')->assertSee('Points calculation breakdown');
        $this->assertDatabaseCount('point_transactions', 0);

        $this->patch($this->approvalUrl($submission), [
            'decision' => 'approved',
            'amount' => 99999,
            'balance_after' => 99999,
            'submitted_at' => '2035-01-01 00:00:00',
        ])->assertRedirect(route('teacher.approvals.show', $submission));

        $award = $submission->pointTransaction()->sole();
        $this->assertSame(SubmissionStatus::Approved, $submission->fresh()->status);
        $this->assertSame(PointTransactionType::Earned, $award->type);
        $this->assertSame(40, $award->amount);
        $this->assertSame(40, $award->balance_after);
        $this->assertSame($student->id, $award->wallet->student_id);
        $this->assertSame(40, $award->wallet->balance);
        $this->assertSame(25_250_000, $award->scoring['elapsed_microseconds']);
        $this->assertSame(100_000_000, $award->scoring['allowed_microseconds']);
        $this->assertSame('2035-02-03T04:05:31.373456Z', $award->scoring['submitted_at']);
        $this->assertSame('2038-02-03', $award->created_at->format('Y-m-d'));
        $this->get(route('teacher.approvals.show', $submission))->assertSee('40 points credited')->assertDontSee('Potential award:');
        $this->actingAs($student)->get(route('student.tasks.show', $submission->assignment->task))->assertSee('40 points credited');
    }

    public function test_only_the_approved_revision_earns_points_and_other_tasks_accumulate(): void
    {
        $teacher = $this->teacher();
        $student = $this->student();
        $first = $this->attempt($teacher, $student, elapsed: 5_000_000);
        $this->actingAs($teacher)->patch($this->approvalUrl($first), [
            'decision' => 'revision_required', 'feedback' => 'Please revise the example.',
        ])->assertRedirect();

        $second = Submission::factory()->for($first->assignment, 'assignment')->create([
            'attempt_number' => 2,
            'submitted_at' => $first->assignment->assigned_at->addSeconds(75),
        ]);
        $other = $this->attempt($teacher, $student, elapsed: 0);
        $this->assertDatabaseCount('point_transactions', 0);

        $this->patch($this->approvalUrl($second), ['decision' => 'approved'])->assertRedirect();
        $this->patch($this->approvalUrl($other), ['decision' => 'approved'])->assertRedirect();
        $this->patch($this->approvalUrl($second), ['decision' => 'approved'])->assertStatus(409);
        $wallet = $student->pointWallet()->sole();

        $this->assertNull($first->pointTransaction);
        $this->assertSame(20, $second->pointTransaction->amount);
        $this->assertSame(75_000_000, $second->pointTransaction->scoring['elapsed_microseconds']);
        $this->assertSame(70, $wallet->balance);
        $this->assertSame([20, 70], $wallet->transactions()->orderBy('id')->pluck('balance_after')->all());
        $this->assertEquals($wallet->balance, $wallet->transactions()->sum('amount'));
        $this->assertDatabaseCount('point_transactions', 2);
    }

    public function test_a_zero_point_award_is_recorded_and_is_not_awarded_again(): void
    {
        $teacher = $this->teacher();
        $student = $this->student();
        $submission = $this->attempt($teacher, $student, elapsed: 100_000_000, minimum: 0);
        $this->actingAs($teacher)->patch($this->approvalUrl($submission), ['decision' => 'approved'])->assertRedirect();
        $this->patch($this->approvalUrl($submission), ['decision' => 'approved'])->assertStatus(409);

        $this->assertSame(0, $submission->pointTransaction()->sole()->amount);
        $this->assertSame(0, $student->pointWallet()->sole()->balance);
        $this->assertDatabaseCount('point_transactions', 1);
        $this->actingAs($student)->get(route('student.points.index'))->assertViewHas('awardedTasks', 1);
    }

    public function test_failed_approval_rolls_back_the_written_transaction_and_wallet_update(): void
    {
        $teacher = $this->teacher();
        $student = $this->student();
        $submission = $this->attempt($teacher, $student);
        $wallet = PointWallet::factory()->for($student, 'student')->create();
        DB::unprepared("CREATE TRIGGER reject_point_approval BEFORE UPDATE ON submissions WHEN NEW.status = 'approved' BEGIN SELECT RAISE(ABORT, 'Approval write failed'); END");

        $this->actingAs($teacher)->patch($this->approvalUrl($submission), ['decision' => 'approved'])->assertServerError();
        $this->assertDatabaseCount('point_transactions', 0);
        $this->assertSame(0, $wallet->fresh()->balance);
        $this->assertSame(SubmissionStatus::Pending, $submission->refresh()->status);
        $this->assertNull($submission->reviewed_at);
    }

    public function test_invalid_scoring_and_wallet_overflow_fail_before_approval(): void
    {
        $teacher = $this->teacher();
        $student = $this->student();
        $invalid = $this->attempt($teacher, $student, minimum: 70);
        $valid = $this->attempt($teacher, $student);
        $wallet = PointWallet::factory()->for($student, 'student')->create(['balance' => PHP_INT_MAX]);

        $this->actingAs($teacher)->patch($this->approvalUrl($invalid), ['decision' => 'approved'])->assertSessionHasErrors('points');
        $this->patch($this->approvalUrl($valid), ['decision' => 'approved'])->assertSessionHasErrors('points');
        $this->assertDatabaseCount('point_transactions', 0);
        $this->assertSame(PHP_INT_MAX, $wallet->fresh()->balance);
        $this->assertSame(SubmissionStatus::Pending, $invalid->fresh()->status);
        $this->assertSame(SubmissionStatus::Pending, $valid->fresh()->status);
    }

    public function test_an_assignment_can_have_only_one_award_even_with_another_approved_submission(): void
    {
        $teacher = $this->teacher();
        $student = $this->student();
        $first = $this->attempt($teacher, $student);
        $this->actingAs($teacher)->patch($this->approvalUrl($first), ['decision' => 'approved'])->assertRedirect();
        $second = Submission::factory()->for($first->assignment, 'assignment')->create([
            'attempt_number' => 2,
            'status' => SubmissionStatus::Approved,
        ]);
        $record = $first->pointTransaction()->sole()->getAttributes();
        unset($record['id']);
        $record['submission_id'] = $second->id;
        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('point_transactions')->insert($record);
    }

    public function test_existing_point_transactions_cannot_be_changed_through_the_model(): void
    {
        $transaction = PointTransaction::factory()->create();
        $original = $transaction->amount;

        try {
            $transaction->amount = $original + 1;
            $transaction->save();
            $this->fail('A saved ledger amount was mutable.');
        } catch (LogicException $exception) {
            $this->assertSame('Point transactions are append-only.', $exception->getMessage());
        }
        $this->assertSame($original, $transaction->fresh()->amount);
        $this->expectException(LogicException::class);
        $transaction->fresh()->delete();
    }

    public function test_historical_backfill_defaults_to_a_dry_run_and_explicit_apply_is_idempotent(): void
    {
        $teacher = $this->teacher();
        $student = $this->student();
        $submission = $this->attempt($teacher, $student);
        $submission->status = SubmissionStatus::Approved;
        $submission->reviewed_at = now('UTC');
        $submission->reviewed_by = $teacher->id;
        $submission->save();
        $original = $submission->fresh()->getAttributes();

        $this->artisan('points:backfill', ['--no-interaction' => true])
            ->expectsOutputToContain('Eligible historical awards: 1')->assertSuccessful();
        $this->assertDatabaseCount('point_wallets', 0);
        $this->assertDatabaseCount('point_transactions', 0);
        $this->artisan('points:backfill', ['--apply' => true, '--no-interaction' => true])
            ->expectsOutputToContain('Credited 1 historical awards.')->assertSuccessful();
        $this->artisan('points:backfill', ['--apply' => true, '--no-interaction' => true])
            ->expectsOutputToContain('Credited 0 historical awards.')->assertSuccessful();

        $this->assertEquals($original, $submission->fresh()->getAttributes());
        $this->assertSame(40, $student->pointWallet()->sole()->balance);
        $this->assertDatabaseCount('point_transactions', 1);
    }

    public function test_wallet_pages_and_teacher_points_totals_are_scoped_to_the_authorized_records(): void
    {
        $teacher = $this->teacher();
        $otherTeacher = $this->teacher();
        $student = $this->student();
        $otherStudent = $this->student();
        $teacher->students()->attach($student);

        $own = $this->attempt($teacher, $student, title: 'Visible practice');
        $shared = $this->attempt($otherTeacher, $student, elapsed: 0, title: 'Other teacher practice');
        $private = $this->attempt($otherTeacher, $otherStudent, title: 'Private student practice');
        $this->actingAs($teacher)->patch($this->approvalUrl($own), ['decision' => 'approved'])->assertRedirect();
        foreach ([$shared, $private] as $submission) {
            $this->actingAs($otherTeacher)->patch($this->approvalUrl($submission), ['decision' => 'approved'])->assertRedirect();
        }

        $this->actingAs($teacher)->get(route('teacher.students.show', $student))
            ->assertOk()->assertViewHas('pointsFromTeacher', 40)->assertDontSee('Other teacher practice');
        $this->get(route('teacher.approvals.show', $shared))->assertNotFound();
        $this->get(route('student.points.index'))->assertForbidden();

        $this->actingAs($student)->get(route('student.points.index', ['wallet' => $otherStudent->pointWallet->id]))
            ->assertOk()->assertViewHas('balance', 90)->assertViewHas('awardedTasks', 2)
            ->assertSee('Visible practice')->assertSee('Other teacher practice')->assertDontSee('Private student practice');
        $this->get(route('student.dashboard'))->assertViewHas('pointBalance', 90)->assertSee('Recent points earned');
        $student->must_change_password = true;
        $student->save();
        $this->actingAs($student)->get(route('student.points.index'))->assertRedirect(route('student.password.edit'));
    }

    private function teacher(): User
    {
        return User::factory()->create(['role' => UserRole::Teacher]);
    }

    private function student(): User
    {
        return User::factory()->create(['role' => UserRole::Student]);
    }

    private function approvalUrl(Submission $submission): string
    {
        return route('teacher.approvals.update', $submission);
    }

    private function attempt(User $teacher, User $student, int $elapsed = 25_000_000, int $minimum = 10, string $title = 'Academic practice'): Submission
    {
        $assigned = CarbonImmutable::parse('2035-02-03 04:05:06.123456', 'UTC');
        $task = Task::factory()->for($teacher, 'teacher')->published()->create([
            'title' => $title, 'minimum_points' => $minimum, 'maximum_points' => 50, 'deadline_at' => $assigned->addSeconds(100),
        ]);
        $assignment = TaskAssignment::factory()->for($task)->for($student, 'student')->create(['assigned_at' => $assigned]);

        return Submission::factory()->for($assignment, 'assignment')->create(['submitted_at' => $assigned->modify("{$elapsed} microseconds")]);
    }
}
