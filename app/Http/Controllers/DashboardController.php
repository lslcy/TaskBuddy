<?php

namespace App\Http\Controllers;

use App\Models\Submission;
use App\Models\TaskAssignment;
use App\SubmissionStatus;
use App\TaskStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function teacher(Request $request): View
    {
        $teacher = $request->user();
        $submissions = Submission::query()->forTeacher($teacher);
        $taskCount = $teacher->tasks()->count();
        $counts = [
            'pending' => (clone $submissions)->where('status', SubmissionStatus::Pending)->count(),
            'approved' => (clone $submissions)->where('status', SubmissionStatus::Approved)->count(),
            'revision_required' => TaskAssignment::query()
                ->whereHas('task', fn (Builder $task) => $task->whereBelongsTo($teacher, 'teacher'))
                ->withSubmissionStatus(SubmissionStatus::RevisionRequired)->count(),
        ];
        $recent = $submissions->with(['assignment.task:id,title', 'assignment.student:id,name'])
            ->latest('submitted_at')->orderByDesc('id')->limit(5)->get();

        return view('dashboard.teacher', compact('taskCount', 'counts', 'recent'));
    }

    public function student(Request $request): View
    {
        $assignments = $request->user()->taskAssignments()
            ->whereHas('task', fn (Builder $task) => $task->whereIn('status', [TaskStatus::Published, TaskStatus::Closed]));
        $taskCount = $assignments->count();
        $counts = [
            'awaiting' => (clone $assignments)->whereDoesntHave('submissions')
                ->whereHas('task', fn (Builder $task) => $task->where('status', TaskStatus::Published)->where('deadline_at', '>', now('UTC')->format('Y-m-d H:i:s.u')))
                ->count(),
        ];
        foreach (SubmissionStatus::cases() as $status) {
            $counts[$status->value] = (clone $assignments)->withSubmissionStatus($status)->count();
        }
        $wallet = $request->user()->pointWallet;
        $pointBalance = $wallet?->balance ?? 0;
        $recentPoints = $wallet?->transactions()->earned()->with('assignment.task:id,title')->latest('id')->limit(4)->get()
            ?? collect();

        return view('dashboard.student', compact('taskCount', 'counts', 'pointBalance', 'recentPoints'));
    }
}
