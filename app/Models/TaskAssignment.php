<?php

namespace App\Models;

use App\SubmissionStatus;
use App\TaskStatus;
use Carbon\CarbonInterface;
use Database\Factories\TaskAssignmentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TaskAssignment extends Model
{
    /** @use HasFactory<TaskAssignmentFactory> */
    use HasFactory;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['assigned_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** @return BelongsTo<User, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    /** @return HasMany<Submission, $this> */
    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class);
    }

    /** @return HasOne<Submission, $this> */
    public function latestSubmission(): HasOne
    {
        return $this->hasOne(Submission::class)->ofMany('attempt_number', 'max');
    }

    /** @param Builder<TaskAssignment> $query */
    public function scopeWithSubmissionStatus(Builder $query, SubmissionStatus $status): void
    {
        $query->whereHas('latestSubmission', fn (Builder $submission) => $submission->where('submissions.status', $status));
    }

    public function submissionBlockReason(?Submission $latest, CarbonInterface $now): ?string
    {
        return match (true) {
            $latest?->status === SubmissionStatus::Approved => 'This assignment is complete.',
            $latest?->status === SubmissionStatus::Pending => 'Your latest attempt is pending review.',
            $this->task->status === TaskStatus::Closed => 'This task is closed.',
            $this->task->status !== TaskStatus::Published => 'This task is unpublished.',
            $this->task->deadline_at->lte($now) => 'The submission deadline has passed.',
            default => null,
        };
    }
}
