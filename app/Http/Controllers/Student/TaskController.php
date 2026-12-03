<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\SubmissionStatus;
use App\TaskStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TaskController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->query('search');
        $search = is_string($search) ? Str::limit(trim($search), 255, '') : '';
        $student = $request->user();
        $status = $request->query('status');
        $status = is_string($status) ? SubmissionStatus::tryFrom($status) : null;
        $assigned = $student->assignedTasks();
        $total = $assigned->count();

        if ($status !== null) {
            $assigned->whereIn('tasks.id', $student->taskAssignments()->withSubmissionStatus($status)->select('task_id'));
        }

        $tasks = $assigned->search($search)->with('teacher:id,name')
            ->orderBy('tasks.deadline_at')
            ->orderBy('tasks.id')
            ->paginate(12)
            ->appends(['search' => $search, 'status' => $status?->value]);

        $assignments = $student->taskAssignments()->whereIn('task_id', $tasks->pluck('id'))
            ->with('latestSubmission:id,task_assignment_id,attempt_number,status')
            ->get()->keyBy('task_id');

        return view('student.tasks.index', compact('tasks', 'search', 'status', 'total', 'assignments'));
    }

    public function show(Request $request, string $task): View
    {
        $assignment = $request->user()->taskAssignments()->where('task_id', $task)
            ->whereHas('task', fn (Builder $task) => $task->whereIn('status', [TaskStatus::Published, TaskStatus::Closed]))
            ->with(['task.teacher:id,name', 'latestSubmission'])
            ->firstOrFail();
        $task = $assignment->task;
        $submissions = $assignment->submissions()->with('pointTransaction')->orderByDesc('attempt_number')->paginate(10);
        $blocked = $assignment->submissionBlockReason($assignment->latestSubmission, now('UTC'));

        return view('student.tasks.show', compact('task', 'assignment', 'submissions', 'blocked'));
    }
}
