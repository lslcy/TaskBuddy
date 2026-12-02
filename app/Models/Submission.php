<?php

namespace App\Models;

use App\SubmissionStatus;
use Carbon\CarbonInterval;
use Database\Factories\SubmissionFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Hidden(['attachment_path'])]
class Submission extends Model
{
    /** @use HasFactory<SubmissionFactory> */
    use HasFactory;

    protected $attributes = ['status' => 'pending'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'attempt_number' => 'integer',
            'attachment_size' => 'integer',
            'submitted_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
            'status' => SubmissionStatus::class,
        ];
    }

    /** @return BelongsTo<TaskAssignment, $this> */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(TaskAssignment::class, 'task_assignment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return HasOne<PointTransaction, $this> */
    public function pointTransaction(): HasOne
    {
        return $this->hasOne(PointTransaction::class);
    }

    /** @param Builder<Submission> $query */
    public function scopeForTeacher(Builder $query, User $teacher): void
    {
        $query->whereHas('assignment.task', fn (Builder $task) => $task->whereBelongsTo($teacher, 'teacher'));
    }

    /** @param Builder<Submission> $query */
    public function scopeForStudent(Builder $query, User $student): void
    {
        $query->whereHas('assignment', fn (Builder $assignment) => $assignment->whereBelongsTo($student, 'student'));
    }

    public function elapsed(): string
    {
        $seconds = max(0, (int) $this->assignment->assigned_at->diffInSeconds($this->submitted_at));

        return CarbonInterval::seconds($seconds)->cascade()->forHumans(short: true);
    }
}
