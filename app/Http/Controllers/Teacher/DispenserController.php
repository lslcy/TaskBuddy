<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\DispenserCompartment;
use App\Models\DispenserDevice;
use App\Models\Redemption;
use App\RedemptionStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;

final class DispenserController extends Controller
{
    public function __invoke(): View
    {
        $status = $this->deviceStatus();
        $device = $status['device'];
        $events = $device?->events()->latest('id')->limit(8)->get() ?? collect();
        $compartments = DispenserCompartment::query()->with('reward:id,name')->orderBy('code')->get();
        $review = Redemption::query()->where('status', RedemptionStatus::NeedsReview);
        $reviewCount = $review->count();
        $reviewQueue = $review->latest('id')->limit(5)->get(['reference', 'reward_name_snapshot', 'compartment_code_snapshot', 'updated_at']);

        return view('teacher.dispenser.index', $status + compact('events', 'compartments', 'reviewQueue', 'reviewCount'));
    }

    public function status(): Response
    {
        return response()->view('teacher.dispenser.status', $this->deviceStatus())->header('Cache-Control', 'no-store');
    }

    /** @return array{device: ?DispenserDevice, connection: string} */
    private function deviceStatus(): array
    {
        $device = DispenserDevice::query()->where('dispenser_slot', DispenserDevice::SLOT)->first();

        return [
            'device' => $device,
            'connection' => $device?->connectionStatus(now('UTC')) ?? 'Not registered',
        ];
    }
}
