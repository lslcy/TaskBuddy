<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\RfidCardStatus;
use App\Services\Redemptions;
use App\Services\RfidRegistration;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RfidController extends Controller
{
    public const PASSWORD_TIMEOUT = 300;

    public function index(Request $request, Redemptions $redemptions): View
    {
        $student = $request->user();
        $redemptions->expireDue($student->id);
        $active = $student->activeRfidCard()->first();
        $pending = $student->rfidCards()->where('status', RfidCardStatus::Pending)
            ->with('registrar:id,name')->latest('id')->paginate(5, pageName: 'request_page');
        $history = $student->rfidCards()->with(['events' => fn ($events) => $events->with('actor:id,name')->orderBy('id')])
            ->latest('id')->paginate(8, pageName: 'card_page');
        $wallet = $student->pointWallet()->first();
        $balance = $wallet?->availableBalance() ?? 0;
        $passwordConfirmed = (int) $request->session()->get('auth.password_confirmed_at', 0) >= now()->timestamp - self::PASSWORD_TIMEOUT;

        return view('student.rfid.index', compact('active', 'pending', 'history', 'balance', 'wallet', 'passwordConfirmed'));
    }

    public function password(): View
    {
        return view('student.rfid.password');
    }

    public function verifyPassword(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['bail', 'required', 'string', 'max:1024', 'current_password']]);
        $request->session()->regenerate(true);
        $request->session()->passwordConfirmed();
        $request->session()->forget('url.intended');

        return to_route('student.rfid.index')->with('status', 'Password confirmed. Card changes are unlocked for five minutes.');
    }

    public function confirm(Request $request, string $card, RfidRegistration $registration): RedirectResponse
    {
        if (! $registration->confirm($request->user(), $card)) {
            return to_route('student.rfid.index')->withErrors([
                'card' => 'This request expired because the initiating teacher is no longer on your roster.',
            ]);
        }

        return to_route('student.rfid.index')->with('status', 'RFID card confirmed and active.');
    }

    public function reject(Request $request, string $card, RfidRegistration $registration): RedirectResponse
    {
        $registration->reject($request->user(), $card);

        return to_route('student.rfid.index')->with('status', 'Registration request rejected.');
    }

    public function revoke(Request $request, string $card, RfidRegistration $registration): RedirectResponse
    {
        $registration->reportLost($request->user(), $card);

        return to_route('student.rfid.index')->with('status', 'Lost card revoked. Your points are still in your wallet.');
    }
}
