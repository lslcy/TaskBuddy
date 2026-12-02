<?php

namespace App\Models;

use App\TaskStatus;
use Carbon\CarbonInterface;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property list<int>|null $draft_student_ids Null selects the whole roster at publication. */
#[Fillable(['title', 'subject', 'description', 'maximum_points', 'minimum_points', 'deadline_at', 'draft_student_ids'])]
class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory;

    public const ACADEMIC_TIMEZONE = 'Asia/Manila';

    protected $attributes = ['status' => 'draft'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => TaskStatus::class,
            'maximum_points' => 'integer',
            'minimum_points' => 'integer',
            'deadline_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'draft_student_ids' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    /** @return HasMany<TaskAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(TaskAssignment::class);
    }

    /** @param Builder<Task> $query */
    public function scopeSearch(Builder $query, string $search): void
    {
        if ($search === '') {
            return;
        }

        $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

        $query->where(function (Builder $task) use ($pattern): void {
            $task->whereRaw("tasks.title LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("tasks.subject LIKE ? ESCAPE '!'", [$pattern]);
        });
    }

    public function localDeadline(): CarbonInterface
    {
        return $this->deadline_at->setTimezone(self::ACADEMIC_TIMEZONE);
    }

    public function studentStatus(): string
    {
        if ($this->status === TaskStatus::Closed) {
            return 'Closed';
        }

        return $this->deadline_at->isPast() ? 'Overdue' : 'Active';
    }
}
