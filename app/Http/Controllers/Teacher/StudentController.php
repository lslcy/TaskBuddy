<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\PointTransaction;
use App\Models\StudentProfile;
use App\Models\User;
use App\RfidCardStatus;
use App\Services\RfidRegistration;
use App\UserRole;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StudentController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->query('search');
        $search = is_string($search) ? Str::limit(trim($search), 255, '') : '';
        $roster = $request->user()->students();
        $total = $roster->count();

        if ($search !== '') {
            $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

            $roster->where(function (Builder $student) use ($pattern): void {
                $student->whereRaw("users.name LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("users.email LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereHas('studentProfile', fn (Builder $profile) => $profile
                        ->whereRaw("student_number LIKE ? ESCAPE '!'", [$pattern]));
            });
        }

        $students = $roster->with('studentProfile:id,user_id,student_number')
            ->orderBy('users.name')
            ->orderBy('users.id')
            ->paginate(15, ['users.id', 'users.name', 'users.email'])
            ->appends(['search' => $search]);

        return view('teacher.students.index', compact('students', 'search', 'total'));
    }

    public function create(): View
    {
        return view('teacher.students.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge(['email' => Str::lower($email)]);
        }

        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'student_number' => ['bail', 'required', 'string', 'regex:/\A[0-9]{1,6}\z/', Rule::unique(StudentProfile::class)],
            'email' => ['bail', 'required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'password' => ['bail', 'required', 'string', 'confirmed', 'min:8', 'regex:/\A[^\x00]{1,72}\z/'],
        ], [
            'student_number.regex' => 'Use up to six digits for the student number.',
            'password.regex' => 'Use a password of up to 72 bytes without null characters.',
        ]);

        try {
            $student = DB::transaction(function () use ($request, $input): User {
                $student = new User([
                    'name' => $input['name'],
                    'email' => $input['email'],
                    'password' => $input['password'],
                ]);
                $student->role = UserRole::Student;
                $student->must_change_password = true;
                $student->saveOrFail();

                $student->studentProfile()->create(['student_number' => $input['student_number']]);
                $student->pointWallet()->create();
                $request->user()->students()->attach($student);

                return $student;
            });
        } catch (UniqueConstraintViolationException $exception) {
            $errors = [];
            if (User::query()->where('email', $input['email'])->exists()) {
                $errors['email'] = 'The email has already been taken.';
            }
            if (StudentProfile::query()->where('student_number', $input['student_number'])->exists()) {
                $errors['student_number'] = 'The student number has already been taken.';
            }
            if ($errors === []) {
                throw $exception;
            }

            throw ValidationException::withMessages($errors);
        }

        return to_route('teacher.students.show', $student)
            ->with('status', 'Student added to your roster.');
    }

    public function show(Request $request, string $student): View
    {
        $student = $request->user()->students()->select('users.id', 'users.name', 'users.email')
            ->with(['studentProfile:id,user_id,student_number', 'activeRfidCard:id,student_id,status'])
            ->withCount(['rfidCards as pending_cards_count' => fn (Builder $cards) => $cards->where('status', RfidCardStatus::Pending)])
            ->findOrFail($student);

        $teacher = $request->user();
        $pointsFromTeacher = PointTransaction::query()->earned()
            ->whereHas('assignment', fn (Builder $assignment) => $assignment->whereBelongsTo($student, 'student')
                ->whereHas('task', fn (Builder $task) => $task->whereBelongsTo($teacher, 'teacher')))
            ->sum('amount');

        return view('teacher.students.show', compact('student', 'pointsFromTeacher'));
    }

    public function destroy(Request $request, string $student, RfidRegistration $registration): RedirectResponse
    {
        DB::transaction(function () use ($request, $student, $registration): void {
            $teacher = $request->user();
            $student = User::query()->where('role', UserRole::Student)->lockForUpdate()->findOrFail($student);
            abort_unless($teacher->students()->detach($student->id) === 1, 404);
            $registration->invalidateRosterRequests($teacher, $student);
        }, 3);

        return to_route('teacher.students.index')->with('status', 'Student removed from your roster.');
    }
}
