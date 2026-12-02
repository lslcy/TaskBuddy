<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class StudentPasswordController extends Controller
{
    public function edit(Request $request): View|RedirectResponse
    {
        if (! $request->user()->must_change_password) {
            return to_route('student.dashboard');
        }

        return view('auth.student-password');
    }

    public function update(Request $request): RedirectResponse
    {
        if (! $request->user()->must_change_password) {
            return to_route('student.dashboard');
        }

        $input = $request->validate([
            'current_password' => ['required', 'string', 'max:1024'],
            'password' => ['bail', 'required', 'string', 'confirmed', 'different:current_password', 'min:8', 'regex:/\A[^\x00]{1,72}\z/'],
        ], [
            'password.regex' => 'Use a password of up to 72 bytes without null characters.',
            'password.different' => 'Choose a password different from your temporary password.',
        ]);

        DB::transaction(function () use ($request, $input): void {
            $student = User::query()->lockForUpdate()->findOrFail($request->user()->getKey());

            abort_unless($student->must_change_password, 409, 'Your password has already been changed. Sign in again.');

            if (! Hash::check($input['current_password'], $student->password)) {
                throw ValidationException::withMessages([
                    'current_password' => 'Your temporary password is incorrect.',
                ]);
            }

            $student->password = $input['password'];
            $student->must_change_password = false;
            $student->saveOrFail();
        });

        $request->user()->refresh();
        $request->session()->regenerate(true);

        return to_route('student.dashboard')->with('status', 'Your password was updated.');
    }
}
