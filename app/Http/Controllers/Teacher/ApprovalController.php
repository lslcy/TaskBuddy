<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Submission;
use App\Models\TaskAssignment;
use App\Services\PointLedger;
use App\Services\PointsCalculator;
use App\SubmissionStatus;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use OverflowException;

class ApprovalController extends Controller
{
    public function __construct(private PointLedger $ledger, private PointsCalculator $calculator) {}

    public function index(Request $request): View
    {
        $owned = Submission::query()->forTeacher($request->user());
        $counts = (clone $owned)->selectRaw('status, count(*) as total')->groupBy('status')->toBase()->pluck('total', 'status');
        $search = $request->query('search');
        $search = is_string($search) ? Str::limit(trim($search), 255, '') : '';
        $filter = $request->query('status');
        $status = is_string($filter) ? SubmissionStatus::tryFrom($filter) : null;

        if ($status !== null) {
            $owned->where('submissions.status', $status);
        }

        if ($search !== '') {
            $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $owned->where(function (Builder $attempt) use ($pattern, $search): void {
                $attempt->whereHas('assignment.student', fn (Builder $student) => $student->whereRaw("users.name LIKE ? ESCAPE '!'", [$pattern]))
                    ->orWhereHas('assignment.student.studentProfile', fn (Builder $profile) => $profile->whereRaw("student_number LIKE ? ESCAPE '!'", [$pattern]))
                    ->orWhereHas('assignment.task', fn (Builder $task) => $task->search($search));
            });
        }

        $submissions = $owned->with(['assignment.task:id,title,subject', 'assignment.student:id,name', 'assignment.student.studentProfile:id,user_id,student_number'])
            ->latest('submitted_at')->orderByDesc('id')->paginate(15)
            ->appends(['search' => $search, 'status' => $status?->value]);

        return view('teacher.approvals.index', compact('submissions', 'counts', 'search', 'status'));
    }

    public function show(Request $request, string $submission): View
    {
        $submission = Submission::query()->forTeacher($request->user())
            ->with(['assignment.task', 'assignment.student.studentProfile', 'assignment.latestSubmission', 'pointTransaction'])
            ->findOrFail($submission);
        $previous = $submission->assignment->submissions()
            ->where('attempt_number', '<', $submission->attempt_number)
            ->orderByDesc('attempt_number')->paginate(10);
        $canReview = $submission->status === SubmissionStatus::Pending && $submission->is($submission->assignment->latestSubmission);
        $potential = null;
        $pointsError = null;

        if ($canReview) {
            try {
                $potential = $this->calculator->calculate($submission->assignment, $submission);
            } catch (DomainException $exception) {
                $pointsError = $exception->getMessage();
            }
        }

        return view('teacher.approvals.show', compact('submission', 'previous', 'canReview', 'potential', 'pointsError'));
    }

    public function update(Request $request, string $submission): RedirectResponse
    {
        $teacher = $request->user();
        $attempt = Submission::query()->forTeacher($teacher)->findOrFail($submission);
        $input = $request->validate([
            'decision' => ['required', Rule::in([SubmissionStatus::Approved->value, SubmissionStatus::RevisionRequired->value])],
            'feedback' => ['required_if:decision,revision_required', 'nullable', 'string', 'max:8000'],
        ], [
            'feedback.required_if' => 'Enter feedback so the student knows what to revise.',
        ]);
        $decision = SubmissionStatus::from($input['decision']);

        try {
            $amount = DB::transaction(function () use ($teacher, $attempt, $decision, $input): ?int {
                $assignment = TaskAssignment::query()->lockForUpdate()->findOrFail($attempt->task_assignment_id);
                $latest = $assignment->submissions()->orderByDesc('attempt_number')->lockForUpdate()->first();

                abort_unless($latest?->is($attempt) && $latest->status === SubmissionStatus::Pending, 409, 'Only the newest pending attempt can be reviewed.');

                $latest->status = $decision;
                $award = $decision === SubmissionStatus::Approved ? $this->ledger->awardAcademic($assignment, $latest) : null;
                $latest->reviewer()->associate($teacher);
                $latest->reviewed_at = now('UTC')->startOfSecond();
                $latest->feedback = $input['feedback'] ?? null;
                $latest->saveOrFail();

                return $award?->amount;
            }, attempts: 3);
        } catch (DomainException|OverflowException $exception) {
            throw ValidationException::withMessages(['points' => $exception->getMessage()]);
        }

        return to_route('teacher.approvals.show', $attempt)->with('status', $amount !== null
            ? "Submission approved. The assignment is complete. {$amount} points credited."
            : 'Submission returned for revision.');
    }
}
