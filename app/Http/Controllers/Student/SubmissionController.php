<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Submission;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Rules\AcademicAttachment;
use App\TaskStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class SubmissionController extends Controller
{
    public function store(Request $request, string $task): RedirectResponse
    {
        $assignmentId = $request->user()->taskAssignments()
            ->where('task_id', $task)
            ->whereHas('task', fn (Builder $task) => $task->whereIn('status', [TaskStatus::Published, TaskStatus::Closed]))
            ->firstOrFail()->getKey();

        $attachmentRule = new AcademicAttachment;
        $input = $request->validate([
            'answer_text' => ['required_without:attachment', 'nullable', 'string', 'max:16000'],
            'attachment' => ['bail', 'required_without:answer_text', 'nullable', 'file', 'max:10240', $attachmentRule],
        ], [
            'answer_text.required_without' => 'Enter a written answer or attach a file.',
            'attachment.required_without' => 'Attach a file or enter a written answer.',
            'attachment.max' => 'The attachment may not be larger than 10 MB.',
        ]);

        $storage = Storage::disk('submissions');
        $storedFilename = null;

        try {
            DB::transaction(function () use ($task, $assignmentId, $input, $attachmentRule, $storage, &$storedFilename): void {
                $lockedTask = Task::query()->lockForUpdate()->findOrFail($task);
                $assignment = TaskAssignment::query()->lockForUpdate()->findOrFail($assignmentId);
                $assignment->setRelation('task', $lockedTask);
                $latest = $assignment->submissions()->orderByDesc('attempt_number')->lockForUpdate()->first();
                $submittedAt = now('UTC');

                $blocked = $assignment->submissionBlockReason($latest, $submittedAt);
                if ($blocked !== null) {
                    throw ValidationException::withMessages(['submission' => $blocked]);
                }

                $submission = new Submission;
                $submission->assignment()->associate($assignment);
                $submission->attempt_number = ($latest?->attempt_number ?? 0) + 1;
                $submission->answer_text = $input['answer_text'] ?? null;
                $submission->submitted_at = $submittedAt;

                $attachment = $input['attachment'] ?? null;
                if ($attachment !== null) {
                    $storedFilename = (string) Str::uuid();
                    $storage->putFileAs('', $attachment, $storedFilename);
                    $originalName = preg_replace('/[\x00-\x1F\x7F]/', '', mb_scrub($attachment->getClientOriginalName(), 'UTF-8'));
                    $submission->attachment_path = $storedFilename;
                    $submission->attachment_original_name = Str::substr($originalName, 0, 255);
                    $submission->attachment_mime_type = $attachmentRule->mimeType();
                    $submission->attachment_size = $attachment->getSize();
                }

                $submission->saveOrFail();
            });
        } catch (Throwable $exception) {
            if ($storedFilename !== null) {
                try {
                    $storage->delete($storedFilename);
                } catch (Throwable $cleanupError) {
                    report($cleanupError);
                }
            }

            throw $exception;
        }

        return to_route('student.tasks.show', $task)->with('status', 'Submission sent for review.');
    }
}
