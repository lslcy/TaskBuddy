<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\User;
use App\TaskStatus;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TaskController extends Controller
{
    public function index(Request $request): View
    {
        $teacher = $request->user();
        $search = $request->query('search');
        $search = is_string($search) ? Str::limit(trim($search), 255, '') : '';
        $statusInput = $request->query('status');
        $status = is_string($statusInput) ? TaskStatus::tryFrom($statusInput) : null;

        $total = $teacher->tasks()->count();
        $assignmentCount = TaskAssignment::query()
            ->whereHas('task', fn (Builder $task) => $task->where('teacher_id', $teacher->getKey()))
            ->count();

        $query = $teacher->tasks()->search($search)->withCount('assignments');
        if ($status !== null) {
            $query->where('tasks.status', $status->value);
        }

        $tasks = $query->latest('tasks.id')->paginate(12)->appends([
            'search' => $search,
            'status' => $status?->value,
        ]);

        return view('teacher.tasks.index', compact('tasks', 'search', 'status', 'total', 'assignmentCount'));
    }

    public function create(Request $request): View
    {
        return $this->form($request->user());
    }

    public function store(Request $request): RedirectResponse
    {
        $task = $request->user()->tasks()->create($this->draftData($request));

        return to_route('teacher.tasks.show', $task)->with('status', 'Draft saved.');
    }

    public function show(Request $request, string $task): View
    {
        $teacher = $request->user();
        $task = $teacher->tasks()->findOrFail($task);
        $plannedCount = 0;
        $assignments = null;

        if ($task->status === TaskStatus::Draft) {
            $roster = $teacher->students();
            if ($task->draft_student_ids !== null) {
                $roster->whereKey($task->draft_student_ids);
            }
            $plannedCount = $roster->count();
        } else {
            $assignments = $task->assignments()
                ->with(['student:id,name', 'student.studentProfile:id,user_id,student_number'])
                ->orderBy('id')
                ->paginate(15);
        }

        return view('teacher.tasks.show', compact('task', 'plannedCount', 'assignments'));
    }

    public function edit(Request $request, string $task): View
    {
        $task = $request->user()->tasks()->findOrFail($task);
        abort_unless($task->status === TaskStatus::Draft, 409, 'Only drafts can be edited.');

        return $this->form($request->user(), $task);
    }

    public function update(Request $request, string $task): RedirectResponse
    {
        DB::transaction(function () use ($request, $task): void {
            $draft = $this->lockedTask($request->user(), $task);
            abort_unless($draft->status === TaskStatus::Draft, 409, 'Only drafts can be edited.');
            $draft->fill($this->draftData($request))->saveOrFail();
        });

        return to_route('teacher.tasks.show', $task)->with('status', 'Draft updated.');
    }

    public function publish(Request $request, string $task): RedirectResponse
    {
        $teacher = $request->user();
        DB::transaction(function () use ($teacher, $task): void {
            $draft = $this->lockedTask($teacher, $task);
            abort_unless($draft->status === TaskStatus::Draft, 409, 'Only drafts can be published.');

            $roster = $teacher->students();
            $selectedIds = $draft->draft_student_ids;
            if ($selectedIds !== null) {
                $roster->whereKey($selectedIds);
            }
            $studentIds = $roster->lockForUpdate()->pluck('users.id');

            if ($selectedIds !== null && $studentIds->count() !== count($selectedIds)) {
                throw ValidationException::withMessages([
                    'student_ids' => 'The roster has changed. Edit this draft and review the selected students.',
                ]);
            }
            if ($studentIds->isEmpty()) {
                throw ValidationException::withMessages(['student_ids' => 'Select at least one current roster student before publishing.']);
            }

            $publishedAt = now('UTC');
            if ($draft->deadline_at->lte($publishedAt)) {
                throw ValidationException::withMessages(['deadline_at' => 'Set a future deadline before publishing.']);
            }

            foreach ($studentIds->chunk(500) as $studentChunk) {
                TaskAssignment::query()->insert($studentChunk->map(fn ($studentId): array => [
                    'task_id' => $draft->getKey(),
                    'student_id' => $studentId,
                    'assigned_at' => $publishedAt->format('Y-m-d H:i:s.u'),
                    'created_at' => $publishedAt,
                    'updated_at' => $publishedAt,
                ])->all());
            }

            $draft->status = TaskStatus::Published;
            $draft->published_at = $publishedAt;
            $draft->draft_student_ids = null;
            $draft->saveOrFail();
        }, attempts: 3);

        return to_route('teacher.tasks.show', $task)->with('status', 'Task published and assignments created.');
    }

    public function close(Request $request, string $task): RedirectResponse
    {
        DB::transaction(function () use ($request, $task): void {
            $published = $this->lockedTask($request->user(), $task);
            abort_unless($published->status === TaskStatus::Published, 409, 'Only published tasks can be closed.');
            $published->status = TaskStatus::Closed;
            $published->saveOrFail();
        });

        return to_route('teacher.tasks.show', $task)->with('status', 'Task closed.');
    }

    public function destroy(Request $request, string $task): RedirectResponse
    {
        DB::transaction(function () use ($request, $task): void {
            $draft = $this->lockedTask($request->user(), $task);
            abort_unless($draft->status === TaskStatus::Draft, 409, 'Only drafts can be deleted.');
            $draft->deleteOrFail();
        });

        return to_route('teacher.tasks.index')->with('status', 'Draft deleted.');
    }

    private function form(User $teacher, ?Task $task = null): View
    {
        $students = $teacher->students()->with('studentProfile:id,user_id,student_number')
            ->orderBy('users.name')
            ->get(['users.id', 'users.name']);

        return view('teacher.tasks.form', compact('task', 'students'));
    }

    private function lockedTask(User $teacher, string $task): Task
    {
        return $teacher->tasks()->lockForUpdate()->findOrFail($task);
    }

    /** @return array{title: string, subject: string, description: string, maximum_points: int, minimum_points: int, deadline_at: CarbonInterface, draft_student_ids: list<int>|null} */
    private function draftData(Request $request): array
    {
        $input = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:16000'],
            'maximum_points' => ['required', 'integer', 'between:1,4294967295'],
            'minimum_points' => ['required', 'integer', 'between:0,4294967295', 'lte:maximum_points'],
            'deadline_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'audience' => ['required', Rule::in(['all', 'selected'])],
            'student_ids' => ['exclude_unless:audience,selected', 'required', 'array', 'list', 'min:1'],
            'student_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ], [
            'student_ids.required' => 'Select at least one student from your roster.',
            'student_ids.*.distinct' => 'Select each student once.',
            'deadline_at.date_format' => 'Enter a valid deadline date and time in Asia/Manila.',
        ]);

        $selectedIds = null;
        if ($input['audience'] === 'selected') {
            $selectedIds = array_map('intval', $input['student_ids']);
            if ($request->user()->students()->whereKey($selectedIds)->count() !== count($selectedIds)) {
                throw ValidationException::withMessages(['student_ids' => 'Select only students in your roster.']);
            }
        }

        $deadline = Date::createFromFormat('!Y-m-d\TH:i', $input['deadline_at'], Task::ACADEMIC_TIMEZONE)->utc();
        if ($deadline->year < 1000) {
            throw ValidationException::withMessages(['deadline_at' => 'Enter a deadline in year 1000 or later.']);
        }

        return [
            'title' => $input['title'],
            'subject' => $input['subject'],
            'description' => $input['description'],
            'maximum_points' => (int) $input['maximum_points'],
            'minimum_points' => (int) $input['minimum_points'],
            'deadline_at' => $deadline,
            'draft_student_ids' => $selectedIds,
        ];
    }
}
