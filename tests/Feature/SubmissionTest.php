<?php

namespace Tests\Feature;

use App\Models\StudentProfile;
use App\Models\Submission;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\User;
use App\SubmissionStatus;
use App\TaskStatus;
use App\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

class SubmissionTest extends TestCase
{
    /** @var list<resource> */
    private array $temporaryUploads = [];

    /** @var list<string> */
    private array $temporaryArchives = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', DB::getDefaultConnection());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
        Storage::fake('submissions');
        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2031-07-15 01:23:45', 'UTC'));
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryUploads as $stream) {
            fclose($stream);
        }
        foreach ($this->temporaryArchives as $path) {
            unlink($path);
        }

        parent::tearDown();
    }

    /** @return array<string, array{bool, bool}> */
    public static function submissionMethods(): array
    {
        return [
            'written answer' => [true, false],
            'attachment' => [false, true],
            'both' => [true, true],
        ];
    }

    #[DataProvider('submissionMethods')]
    public function test_student_can_submit_work_using_the_server_timestamp(bool $written, bool $file): void
    {
        $assignment = TaskAssignment::factory()->create();
        $input = ['submitted_at' => '2000-01-01 00:00:00', 'status' => 'approved', 'attempt_number' => 15];
        $answer = $written ? 'Here is my <em>answer</em>.' : null;
        if ($written) {
            $input['answer_text'] = $answer;
        }
        if ($file) {
            $input['attachment'] = $this->file('My Answer.txt', 'The assignment answer is this sentence.');
        }

        $this->actingAs($assignment->student)->post($this->submitUrl($assignment), $input)
            ->assertRedirect(route('student.tasks.show', $assignment->task));
        $submission = $assignment->submissions()->sole();

        $this->assertSame($answer, $submission->answer_text);
        $this->assertSame(1, $submission->attempt_number);
        $this->assertSame(SubmissionStatus::Pending, $submission->status);
        $this->assertSame('2031-07-15 01:23:45.000000', $submission->getRawOriginal('submitted_at'));
        $response = $this->get(route('student.tasks.show', $assignment->task))->assertOk()
            ->assertSee('Submission sent for review.')->assertSee('Jul 15, 2031 at 9:23 AM');
        if ($file) {
            Storage::disk('submissions')->assertExists($submission->attachment_path);
            $this->assertSame('My Answer.txt', $submission->attachment_original_name);
            $this->assertSame('text/plain', $submission->attachment_mime_type);
            $response->assertSee('Download My Answer.txt')->assertDontSee($submission->attachment_path);
        } else {
            $this->assertNull($submission->attachment_path);
        }
        if ($written) {
            $response->assertSee($answer)->assertDontSee($answer, false);
        }
    }

    public function test_empty_work_spoofed_types_and_oversized_files_are_rejected(): void
    {
        $assignment = TaskAssignment::factory()->create();
        $this->actingAs($assignment->student)->from(route('student.tasks.show', $assignment->task))
            ->post($this->submitUrl($assignment), ['answer_text' => '   '])->assertSessionHasErrors('answer_text');
        $this->post($this->submitUrl($assignment), [
            'attachment' => $this->file('spoof.pdf', 'This is plain text with a forged PDF client MIME type.', 'application/pdf'),
        ])->assertSessionHasErrors('attachment');
        $this->post($this->submitUrl($assignment), [
            'attachment' => $this->file('oversized.txt', str_repeat('x', 10 * 1024 * 1024 + 1)),
        ])->assertSessionHasErrors('attachment');
        $this->post($this->submitUrl($assignment), [
            'attachment' => $this->file('disallowed.html', '<!doctype html><html><body>HTML</body></html>'),
        ])->assertSessionHasErrors('attachment');

        $this->assertDatabaseCount('submissions', 0);
        $this->assertSame([], Storage::disk('submissions')->allFiles());
    }

    public function test_a_docx_document_is_accepted_but_a_renamed_zip_archive_is_rejected(): void
    {
        $assignment = TaskAssignment::factory()->create();
        $this->actingAs($assignment->student)->post($this->submitUrl($assignment), [
            'attachment' => $this->archive('ordinary.docx', ['readme.txt' => 'An ordinary archive.']),
        ])->assertSessionHasErrors('attachment');

        $this->post($this->submitUrl($assignment), [
            'attachment' => $this->archive('answer.docx', [
                '[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>',
                'word/document.xml' => '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body/></w:document>',
            ]),
        ])->assertRedirect(route('student.tasks.show', $assignment->task));
        $this->assertSame('application/vnd.openxmlformats-officedocument.wordprocessingml.document', $assignment->submissions()->sole()->attachment_mime_type);
    }

    public function test_only_the_owning_student_and_teacher_can_download_an_attachment(): void
    {
        $assignment = TaskAssignment::factory()->create();
        $studentUrl = route('student.tasks.show', $assignment->task);
        $this->actingAs($assignment->student)->post($this->submitUrl($assignment), [
            'attachment' => $this->file('answer.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n"),
        ])->assertRedirect($studentUrl);
        $attempt = $assignment->submissions()->sole();

        $studentDownload = route('student.submissions.attachment', $attempt);
        $teacherDownload = route('teacher.approvals.attachment', $attempt);
        $this->get($studentDownload)->assertDownload('answer.pdf')
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($this->student())->get($studentDownload)->assertNotFound();
        $this->actingAs($this->teacher())->get($teacherDownload)->assertNotFound();
        $this->actingAs($assignment->task->teacher)->get($teacherDownload)->assertDownload('answer.pdf');

        $attempt->attachment_path = '../academic-private-file';
        $attempt->save();
        $this->get($teacherDownload)->assertNotFound();
    }

    public function test_another_student_and_an_unpublished_task_cannot_receive_submissions(): void
    {
        $assignment = TaskAssignment::factory()->create();
        $this->actingAs($this->student())->post($this->submitUrl($assignment), ['answer_text' => 'Not mine'])->assertNotFound();

        $draft = TaskAssignment::factory()->for(Task::factory(), 'task')->create();
        $this->actingAs($draft->student)->post($this->submitUrl($draft), ['answer_text' => 'Too early'])->assertNotFound();
        $this->assertDatabaseCount('submissions', 0);
    }

    public function test_closed_and_overdue_assignments_reject_work_at_and_after_the_deadline(): void
    {
        $closed = TaskAssignment::factory()->for(Task::factory()->closed(), 'task')->create();
        $dueNow = TaskAssignment::factory()->for(Task::factory()->published()->state(['deadline_at' => now('UTC')]), 'task')->create();
        $overdue = TaskAssignment::factory()->for(Task::factory()->published()->state(['deadline_at' => now('UTC')->subSecond()]), 'task')->create();

        foreach ([$closed, $dueNow, $overdue] as $assignment) {
            $this->actingAs($assignment->student)->from(route('student.tasks.show', $assignment->task))
                ->post($this->submitUrl($assignment), ['answer_text' => 'Too late'])->assertSessionHasErrors('submission');
        }
        $this->assertDatabaseCount('submissions', 0);
    }

    public function test_pending_and_approved_assignments_prevent_more_submissions(): void
    {
        $assignment = TaskAssignment::factory()->create();
        $this->actingAs($assignment->student)->from(route('student.tasks.show', $assignment->task))
            ->post($this->submitUrl($assignment), ['answer_text' => 'First answer'])->assertRedirect();
        $this->post($this->submitUrl($assignment), ['answer_text' => 'Duplicate'])->assertSessionHasErrors('submission');
        $attempt = $assignment->submissions()->sole();
        $this->actingAs($assignment->task->teacher)->patch($this->reviewUrl($attempt), ['decision' => 'approved'])->assertRedirect();

        $this->actingAs($assignment->student)->post($this->submitUrl($assignment), ['answer_text' => 'After approval'])
            ->assertSessionHasErrors('submission');
        $this->get(route('student.tasks.show', $assignment->task))->assertSee('This assignment is complete.');
        $this->assertSame('First answer', $assignment->submissions()->sole()->answer_text);
    }

    public function test_only_the_teachers_own_latest_attempt_can_be_reviewed_and_a_review_is_final(): void
    {
        $assignment = TaskAssignment::factory()->create(['assigned_at' => now('UTC')->subHour()]);
        $old = Submission::factory()->for($assignment, 'assignment')->create();
        $latest = Submission::factory()->for($assignment, 'assignment')->create(['attempt_number' => 2]);
        $this->actingAs($this->teacher())->get(route('teacher.approvals.show', $latest))->assertNotFound();
        $this->patch($this->reviewUrl($latest), ['decision' => 'approved'])->assertNotFound();
        $teacher = $assignment->task->teacher;
        $this->actingAs($teacher)->get(route('teacher.approvals.show', $latest))
            ->assertOk()->assertSee('1h')->assertSee('View attempt 1');
        $this->patch($this->reviewUrl($old), ['decision' => 'approved'])->assertStatus(409);
        $this->patch($this->reviewUrl($latest), [
            'decision' => 'approved', 'reviewed_at' => '2000-01-01 00:00:00', 'reviewed_by' => $this->teacher()->id,
        ])->assertRedirect(route('teacher.approvals.show', $latest));
        $this->patch($this->reviewUrl($latest), ['decision' => 'approved'])->assertStatus(409);
        $this->patch($this->reviewUrl($latest), ['decision' => 'revision_required', 'feedback' => 'A different decision.'])->assertStatus(409);

        $latest->refresh();
        $this->assertSame(SubmissionStatus::Approved, $latest->status);
        $this->assertSame($teacher->id, $latest->reviewed_by);
        $this->assertSame('2031-07-15 01:23:45', $latest->reviewed_at->format('Y-m-d H:i:s'));
        $this->assertNull($latest->feedback);
    }

    public function test_revisions_require_feedback_and_resubmission_preserves_the_old_attempt(): void
    {
        $assignment = TaskAssignment::factory()->create();
        $first = Submission::factory()->for($assignment, 'assignment')->create(['answer_text' => 'First attempt']);
        $this->actingAs($assignment->task->teacher)->from(route('teacher.approvals.show', $first))
            ->patch($this->reviewUrl($first), ['decision' => 'revision_required', 'feedback' => '  '])
            ->assertSessionHasErrors('feedback');
        $this->assertSame(SubmissionStatus::Pending, $first->fresh()->status);

        $this->patch($this->reviewUrl($first), [
            'decision' => 'revision_required', 'feedback' => 'Add an <example>.',
        ])->assertRedirect();
        $this->actingAs($assignment->student)->get(route('student.tasks.show', $assignment->task))->assertOk()
            ->assertSee('Submit a revision')->assertSee('Add an <example>.')->assertDontSee('Add an <example>.', false);

        $this->travel(1)->minutes();
        $this->post($this->submitUrl($assignment), ['answer_text' => 'Second attempt'])->assertRedirect();
        $this->assertSame('First attempt', $first->refresh()->answer_text);
        $this->assertSame(SubmissionStatus::RevisionRequired, $first->status);
        $this->assertSame('Add an <example>.', $first->feedback);
        $second = $assignment->latestSubmission()->sole();
        $this->assertSame(2, $second->attempt_number);
        $this->assertSame('2031-07-15 01:24:45.000000', $second->getRawOriginal('submitted_at'));
        $this->get(route('student.tasks.show', $assignment->task))->assertSee('Attempt 2')->assertSee('Attempt 1');
        $this->actingAs($assignment->task->teacher)->patch($this->reviewUrl($first), ['decision' => 'approved'])->assertStatus(409);
        $this->patch($this->reviewUrl($second), ['decision' => 'approved'])->assertRedirect();
    }

    public function test_closing_a_task_and_removing_its_student_preserve_review_and_download_rights(): void
    {
        $assignment = TaskAssignment::factory()->create();
        $teacher = $assignment->task->teacher;
        $student = $assignment->student;
        $teacher->students()->attach($student);
        $this->actingAs($student)->post($this->submitUrl($assignment), [
            'attachment' => $this->file('answer.txt', 'Work submitted before the deadline.'),
        ])->assertRedirect();
        $attempt = $assignment->submissions()->sole();
        $this->actingAs($teacher)->post(route('teacher.tasks.close', $assignment->task))->assertRedirect();
        $this->delete(route('teacher.students.destroy', $student))->assertRedirect();
        $this->travelTo($assignment->task->deadline_at->addHour());

        $this->get(route('teacher.approvals.attachment', $attempt))->assertDownload('answer.txt');
        $this->patch($this->reviewUrl($attempt), ['decision' => 'revision_required', 'feedback' => 'Please revisit this later.'])->assertRedirect();
        $this->actingAs($student)->get(route('student.submissions.attachment', $attempt))->assertDownload('answer.txt');
        $this->get(route('student.tasks.show', $assignment->task))->assertSee('Revision required')->assertSee('This task is closed.');
        $this->post($this->submitUrl($assignment), ['answer_text' => 'Revision after deadline'])->assertSessionHasErrors('submission');
        $this->assertModelExists($assignment);
    }

    public function test_dashboard_counts_and_approval_filters_are_scoped_and_use_real_records(): void
    {
        $teacher = $this->teacher();
        $student = $this->student();
        StudentProfile::factory()->for($student)->create(['student_number' => '4000123']);
        $pending = $this->assignedTo($teacher, $student, ['title' => 'Integer exercise', 'subject' => 'Math']);
        $approved = $this->assignedTo($teacher, $student);
        $revision = $this->assignedTo($teacher, $student);
        $this->assignedTo($teacher, $student);
        $this->assignedTo($teacher, $student, ['status' => TaskStatus::Closed]);
        $excluded = $this->assignedTo($this->teacher(), $this->student(), ['title' => 'Other teacher Math']);

        Submission::factory()->for($pending, 'assignment')->create();
        Submission::factory()->for($approved, 'assignment')->create(['status' => SubmissionStatus::RevisionRequired]);
        Submission::factory()->for($approved, 'assignment')->create(['attempt_number' => 2, 'status' => SubmissionStatus::Approved]);
        Submission::factory()->for($revision, 'assignment')->create(['status' => SubmissionStatus::RevisionRequired]);
        Submission::factory()->for($excluded, 'assignment')->create();

        $this->actingAs($student)->get(route('student.dashboard'))->assertOk()->assertViewHas('counts', [
            'awaiting' => 1, 'pending' => 1, 'approved' => 1, 'revision_required' => 1,
        ]);
        $this->actingAs($teacher)->get(route('teacher.dashboard'))->assertOk()->assertViewHas('counts', [
            'pending' => 1, 'approved' => 1, 'revision_required' => 1,
        ])->assertSee('Integer exercise')->assertDontSee('Other teacher Math');

        foreach ([$student->name, '4000123', 'Integer', 'Math'] as $search) {
            $this->get(route('teacher.approvals.index', ['search' => $search, 'status' => 'pending']))
                ->assertOk()->assertSee('Integer exercise')->assertDontSee('Other teacher Math')
                ->assertViewHas('submissions', fn ($items): bool => $items->total() === 1)
                ->assertViewHas('counts', fn ($counts): bool => (int) $counts['revision_required'] === 2);
        }
    }

    public function test_failed_submission_write_cleans_up_the_attachment(): void
    {
        $assignment = TaskAssignment::factory()->create();
        DB::unprepared("CREATE TRIGGER reject_submission BEFORE INSERT ON submissions BEGIN SELECT RAISE(ABORT, 'Submission was rejected'); END");
        $this->actingAs($assignment->student)->post($this->submitUrl($assignment), [
            'attachment' => $this->file('answer.txt', 'Temporary upload content.'),
        ])->assertServerError();

        $this->assertDatabaseCount('submissions', 0);
        $this->assertSame([], Storage::disk('submissions')->allFiles());
    }

    public function test_attempt_number_is_unique_per_assignment(): void
    {
        $attempt = Submission::factory()->create();
        $this->expectException(UniqueConstraintViolationException::class);

        Submission::factory()->for($attempt->assignment, 'assignment')->create();
    }

    public function test_new_routes_preserve_roles_password_setup_and_csrf_protection(): void
    {
        $assignment = TaskAssignment::factory()->create();
        $attempt = Submission::factory()->for($assignment, 'assignment')->create();
        $this->get(route('teacher.approvals.index'))->assertRedirect(route('login'));
        $this->actingAs($assignment->student)->get(route('teacher.approvals.index'))->assertForbidden();
        $this->actingAs($assignment->task->teacher)->post($this->submitUrl($assignment), ['answer_text' => 'Teacher request'])->assertForbidden();
        $assignment->student->must_change_password = true;
        $assignment->student->save();
        $this->actingAs($assignment->student)->post($this->submitUrl($assignment), ['answer_text' => 'Before changing password'])
            ->assertRedirect(route('student.password.edit'));
        $this->get(route('student.submissions.attachment', $attempt))->assertRedirect(route('student.password.edit'));

        $this->app->detectEnvironment(fn (): string => 'local');
        $this->actingAs($assignment->task->teacher)->patch($this->reviewUrl($attempt), ['decision' => 'approved'])->assertStatus(419);
    }

    private function submitUrl(TaskAssignment $assignment): string
    {
        return route('student.tasks.submissions.store', $assignment->task_id);
    }

    private function reviewUrl(Submission $submission): string
    {
        return route('teacher.approvals.update', $submission);
    }

    private function teacher(): User
    {
        return User::factory()->create(['role' => UserRole::Teacher]);
    }

    private function student(): User
    {
        return User::factory()->create(['role' => UserRole::Student]);
    }

    /** @param array<string, mixed> $taskState */
    private function assignedTo(User $teacher, User $student, array $taskState = []): TaskAssignment
    {
        $task = Task::factory()->for($teacher, 'teacher')->published()->create($taskState);

        return TaskAssignment::factory()->for($task)->for($student, 'student')->create();
    }

    private function file(string $name, string $contents, ?string $clientType = null): UploadedFile
    {
        $stream = tmpfile();
        $this->temporaryUploads[] = $stream;
        fwrite($stream, $contents);
        fflush($stream);

        return new UploadedFile(stream_get_meta_data($stream)['uri'], $name, $clientType, test: true);
    }

    /** @param array<string, string> $entries */
    private function archive(string $name, array $entries): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'taskbuddy-docx-');
        $this->assertIsString($path);
        $this->temporaryArchives[] = $path;
        $archive = new ZipArchive;
        $this->assertTrue($archive->open($path, ZipArchive::OVERWRITE));
        foreach ($entries as $entryName => $contents) {
            $archive->addFromString($entryName, $contents);
        }
        $this->assertTrue($archive->close());

        return new UploadedFile($path, $name, test: true);
    }
}
