<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\RfidCard;
use App\Models\User;
use App\RfidCardStatus;
use App\Services\RfidRegistration;
use App\Services\RfidUid;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class RfidController extends Controller
{
    public function index(Request $request, RfidUid $uids): View
    {
        $teacher = $request->user();
        $search = $request->query('search');
        $search = is_string($search) ? Str::limit(trim($search), 100, '') : '';
        $status = $request->query('status');
        $status = is_string($status) ? RfidCardStatus::tryFrom($status) : null;
        $queryParameters = ['search' => $search, 'status' => $status?->value];

        $roster = $teacher->students();
        $cards = $this->rosterCards($teacher);
        $totals = (clone $cards)->selectRaw('status, count(*) as total')->groupBy('status')->toBase()->pluck('total', 'status');
        $counts = ['registered' => $totals->sum()];
        foreach (RfidCardStatus::cases() as $option) {
            $counts[$option->value] = (int) ($totals[$option->value] ?? 0);
        }

        if ($search !== '') {
            $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $uid = $uids->normalize($search) ?? (ctype_xdigit($search) && strlen($search) <= 20 ? strtoupper($search) : null);

            $roster->where(function (Builder $student) use ($pattern, $uid, $status): void {
                $this->matchStudent($student, $pattern);
                if ($uid !== null) {
                    $student->orWhereHas('rfidCards', fn (Builder $card) => $card->where('uid', 'like', $uid.'%')
                        ->when($status, fn (Builder $query) => $query->where('status', $status)));
                }
            });
            $cards->where(function (Builder $card) use ($pattern, $uid): void {
                $card->whereHas('student', fn (Builder $student) => $this->matchStudent($student, $pattern));
                if ($uid !== null) {
                    $card->orWhere('uid', 'like', $uid.'%');
                }
            });
        }
        if ($status !== null) {
            $roster->whereHas('rfidCards', fn (Builder $card) => $card->where('status', $status));
            $cards->where('status', $status);
        }

        $students = $roster->select('users.id', 'users.name')
            ->with(['studentProfile:id,user_id,student_number', 'activeRfidCard:id,student_id,status'])
            ->withCount(['rfidCards as pending_cards_count' => fn (Builder $card) => $card->where('status', RfidCardStatus::Pending)])
            ->orderBy('users.name')->orderBy('users.id')
            ->paginate(10, pageName: 'roster_page')->appends($queryParameters);

        $history = $cards->with('student:id,name')->latest('id')->paginate(10, pageName: 'card_page')->appends($queryParameters);

        return view('teacher.rfid.index', compact('students', 'history', 'counts', 'search', 'status'));
    }

    public function create(Request $request): View
    {
        $students = $request->user()->students()->with(['studentProfile:id,user_id,student_number', 'activeRfidCard:id,student_id,status'])
            ->orderBy('users.name')->orderBy('users.id')->get(['users.id', 'users.name']);
        $selected = $request->query('student');
        $selected = is_string($selected) && ctype_digit($selected) ? $students->find($selected)?->id : null;

        return view('teacher.rfid.create', compact('students', 'selected'));
    }

    public function store(Request $request, RfidRegistration $registration): RedirectResponse
    {
        $input = $request->validate([
            'student_id' => ['required', 'integer', 'min:1'],
            'uid' => ['required', 'string', 'max:64'],
            'label' => ['nullable', 'string', 'max:100'],
        ]);

        $card = $registration->requestCard($request->user(), (int) $input['student_id'], $input['uid'], $input['label'] ?? null);

        return to_route('teacher.rfid.show', $card)->with('status', 'Card registration requested. The student needs to confirm it.');
    }

    public function show(Request $request, string $card): View
    {
        $teacher = $request->user();
        $card = $this->rosterCards($teacher)->with([
            'student:id,name',
            'student.studentProfile:id,user_id,student_number',
            'registrar:id,name',
            'events' => fn ($events) => $events->with('actor:id,name')->orderBy('id'),
        ])->findOrFail($card);

        return view('teacher.rfid.show', compact('card'));
    }

    public function destroy(Request $request, string $card, RfidRegistration $registration): RedirectResponse
    {
        $registration->cancel($request->user(), $card);

        return to_route('teacher.rfid.show', $card)->with('status', 'Registration request cancelled.');
    }

    /** @return Builder<RfidCard> */
    private function rosterCards(User $teacher): Builder
    {
        return RfidCard::query()->whereIn('student_id', $teacher->students()->select('users.id'));
    }

    /** @param Builder<User> $student */
    private function matchStudent(Builder $student, string $pattern): void
    {
        $student->whereRaw("users.name LIKE ? ESCAPE '!'", [$pattern])
            ->orWhereHas('studentProfile', fn (Builder $profile) => $profile->whereRaw("student_number LIKE ? ESCAPE '!'", [$pattern]));
    }
}
