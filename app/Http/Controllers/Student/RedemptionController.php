<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\RedemptionStatus;
use App\Services\Redemptions;
use App\Services\RewardAvailability;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RedemptionController extends Controller
{
    public function index(Request $request, Redemptions $redemptions): View
    {
        $student = $request->user();
        $redemptions->expireDue($student->id);
        $active = $student->redemptions()->holding()->first();
        $history = $student->redemptions()->latest('id')->paginate(12);

        return view('student.redemptions.index', compact('history', 'active'));
    }

    public function create(Request $request, string $code, RewardAvailability $availability, Redemptions $redemptions): View
    {
        $redemptions->expireDue();
        $student = $request->user();
        $listing = $availability->listings()->where('code', $code)->firstOrFail();
        $wallet = $student->pointWallet()->first();
        $active = $student->redemptions()->holding()->first();
        $hasCard = $student->activeRfidCard()->exists();
        $confirmation = Crypt::encryptString(json_encode([
            'student' => $student->id,
            'code' => $code,
            'key' => (string) Str::uuid(),
            'reward_id' => $listing->reward_id,
            'points' => $listing->reward->points_cost,
            'deadline' => now('UTC')->addMinutes(10)->timestamp,
        ], JSON_THROW_ON_ERROR));

        return view('student.redemptions.create', compact('listing', 'wallet', 'active', 'hasCard', 'confirmation'));
    }

    public function store(Request $request, string $code, Redemptions $redemptions): RedirectResponse
    {
        $input = $request->validate(['confirmation' => ['required', 'string', 'max:2048']]);
        try {
            $quote = json_decode(Crypt::decryptString($input['confirmation']), true);
        } catch (DecryptException) {
            $quote = null;
        }

        $student = $request->user();
        if (! is_array($quote) || ($quote['student'] ?? null) !== $student->id || ($quote['code'] ?? null) !== $code
            || ! isset($quote['key'], $quote['reward_id'], $quote['points'], $quote['deadline'])) {
            throw ValidationException::withMessages(['reservation' => 'Open the reward confirmation again before reserving.']);
        }

        $redemption = $redemptions->reserveWebsite($student, $code, $quote['key'], $quote);

        return to_route('student.redemptions.show', $redemption->reference)
            ->with('status', $redemption->status === RedemptionStatus::Reserved ? 'Reward reserved.' : 'This confirmation has already been processed.');
    }

    public function show(Request $request, string $reference, Redemptions $redemptions): View
    {
        $student = $request->user();
        $redemptions->expireDue($student->id);
        $redemption = $student->redemptions()->where('reference', $reference)->with('events.actor:id,name')->firstOrFail();

        return view('student.redemptions.show', ['redemption' => $redemption, 'wallet' => $student->pointWallet()->first()]);
    }

    public function cancel(Request $request, string $reference, Redemptions $redemptions): RedirectResponse
    {
        $student = $request->user();
        $student->redemptions()->where('reference', $reference)->firstOrFail();
        $redemption = $redemptions->cancel($student, $reference);

        return to_route('student.redemptions.show', $reference)
            ->with('status', $redemption->status === RedemptionStatus::Cancelled ? 'Reservation cancelled. The holds were released.' : 'The transaction status has been updated.');
    }
}
