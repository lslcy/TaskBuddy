<?php

namespace App\Http\Controllers;

use App\Models\PointTransaction;
use App\Models\Submission;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\RfidCardStatus;
use App\Services\Redemptions;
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
        $now = now('UTC')->format('Y-m-d H:i:s.u');
        $submissions = Submission::query()->forTeacher($teacher);
        $taskCount = $teacher->tasks()->count();
        $studentCount = $teacher->students()->count();
        $taskStatuses = $teacher->tasks()->selectRaw('status, count(*) as total')
            ->groupBy('status')->toBase()->pluck('total', 'status');
        $awardedPoints = PointTransaction::query()->earned()
            ->whereHas('assignment.task', fn (Builder $task) => $task->whereBelongsTo($teacher, 'teacher'))->sum('amount');
        $upcoming = $teacher->tasks()->where('status', TaskStatus::Published)->where('deadline_at', '>', $now)
            ->orderBy('deadline_at')->orderBy('id')->limit(4)->get();
        $counts = [
            'pending' => (clone $submissions)->where('status', SubmissionStatus::Pending)->count(),
            'approved' => (clone $submissions)->where('status', SubmissionStatus::Approved)->count(),
            'revision_required' => TaskAssignment::query()
                ->whereHas('task', fn (Builder $task) => $task->whereBelongsTo($teacher, 'teacher'))
                ->withSubmissionStatus(SubmissionStatus::RevisionRequired)->count(),
        ];
        $activity = $this->submissionActivity(clone $submissions);
        $recent = $submissions->with(['assignment.task:id,title,subject', 'assignment.student:id,name'])
            ->latest('submitted_at')->orderByDesc('id')->limit(5)->get();

        return view('dashboard.teacher', compact('taskCount', 'studentCount', 'taskStatuses', 'awardedPoints', 'upcoming', 'counts', 'activity', 'recent'));
    }

    public function student(Request $request, Redemptions $redemptions): View
    {
        $student = $request->user();
        $redemptions->expireDue($student->id);
        $now = now('UTC')->format('Y-m-d H:i:s.u');
        $assignments = $student->taskAssignments()
            ->whereHas('task', fn (Builder $task) => $task->whereIn('status', [TaskStatus::Published, TaskStatus::Closed]));
        $taskCount = $assignments->count();
        $counts = [
            'awaiting' => (clone $assignments)->whereDoesntHave('submissions')
                ->whereHas('task', fn (Builder $task) => $task->where('status', TaskStatus::Published)->where('deadline_at', '>', $now))
                ->count(),
        ];
        foreach (SubmissionStatus::cases() as $status) {
            $counts[$status->value] = (clone $assignments)->withSubmissionStatus($status)->count();
        }
        $active = $student->assignedTasks()->where('tasks.status', TaskStatus::Published)->where('tasks.deadline_at', '>', $now)
            ->whereNotIn('tasks.id', (clone $assignments)->withSubmissionStatus(SubmissionStatus::Approved)->select('task_id'));
        $activeCount = (clone $active)->count();
        $upcoming = $active->with('teacher:id,name')->orderBy('tasks.deadline_at')->orderBy('tasks.id')->limit(4)->get();
        $wallet = $student->pointWallet()->first();
        $pointBalance = $wallet?->availableBalance() ?? 0;
        $recentPoints = $wallet?->transactions()->earned()->with('assignment.task:id,title')->latest('id')->limit(4)->get()
            ?? collect();
        $hasActiveCard = $student->activeRfidCard()->exists();
        $pendingCards = $student->rfidCards()->where('status', RfidCardStatus::Pending)->count();

        return view('dashboard.student', compact('taskCount', 'counts', 'activeCount', 'upcoming', 'pointBalance', 'wallet', 'recentPoints', 'hasActiveCard', 'pendingCards'));
    }

    /**
     * @param  Builder<Submission>  $query
     * @return list<array{label: string, detail: string, value: int}>
     */
    private function submissionActivity(Builder $query): array
    {
        $firstDay = now(Task::ACADEMIC_TIMEZONE)->toImmutable()->startOfDay()->subDays(6);
        $dates = [];
        for ($index = 0; $index < 7; $index++) {
            $day = $firstDay->addDays($index);
            $dates[] = $day;
            $query->selectRaw("count(case when submitted_at >= ? and submitted_at < ? then 1 end) as day_{$index}", [
                $day->utc()->format('Y-m-d H:i:s'),
                $day->addDay()->utc()->format('Y-m-d H:i:s'),
            ]);
        }

        $totals = $query->where('submitted_at', '>=', $firstDay->utc()->format('Y-m-d H:i:s'))
            ->where('submitted_at', '<', $firstDay->addDays(7)->utc()->format('Y-m-d H:i:s'))
            ->toBase()->first();

        return array_map(fn ($date, int $index): array => [
            'label' => $date->format('D'),
            'detail' => $date->format('M j'),
            'value' => (int) $totals->{'day_'.$index},
        ], $dates, array_keys($dates));
    }
}
