<x-dashboard-layout title="Redemption Details">
    <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1.55fr)_minmax(0,1fr)]">
        <div class="min-w-0">
            @if ($redemption->status->holdsReservation())
                <section class="redemption-banner mb-4">
                    <div class="flex items-start gap-3">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="icon-tile tone-orange"><x-icon name="card" /></span>
                                <x-redemption-status :status="$redemption->status" />
                            </div>
                            <h2 class="mt-3 text-2xl font-extrabold">RFID collection</h2>
                            <p class="panel-caption">Physical collection will be available after ESP32 integration. Your points and one item are held while this transaction is unresolved.</p>
                        </div>
                        <img src="{{ asset('images/taskbuddy-rfid.svg') }}" width="320" height="226" alt="" class="hidden w-32 shrink-0 sm:block">
                    </div>
                    @if ($redemption->status === \App\RedemptionStatus::Reserved)
                        @php($remaining = max(0, $redemption->expires_at->timestamp - now('UTC')->timestamp))
                        <div class="mt-4 rounded-xl bg-white/75 p-3" x-data="reservationCountdown({{ $remaining }})">
                            <p class="text-xs font-semibold text-muted">Time remaining</p>
                            <p class="font-heading text-2xl font-extrabold tabular-nums" role="timer" x-text="display">{{ sprintf('%d:%02d', intdiv($remaining, 60), $remaining % 60) }}</p>
                            <a href="{{ route('student.redemptions.show', $redemption->reference) }}" x-cloak x-show="remaining === 0" class="text-sm font-bold underline">Refresh status</a>
                        </div>
                        <div class="mt-4">
                            <x-rfid-confirmation id="cancel-reservation" :action="route('student.redemptions.cancel', $redemption->reference)"
                                label="Cancel Reservation" title="Cancel this reservation?" icon="gift" kind="danger"
                                message="This releases the reserved points and item." confirm-label="Confirm Cancellation" />
                        </div>
                    @elseif ($redemption->status === \App\RedemptionStatus::NeedsReview)
                        <p class="mt-3 text-sm font-bold">An inventory manager must verify the physical outcome.</p>
                    @endif
                </section>
            @endif

            @if ($errors->any())<p role="alert" class="inventory-error mb-3 rounded-lg bg-red-50 p-3">{{ $errors->first() }}</p>@endif
            <x-redemption-details :redemption="$redemption" />
        </div>
        <x-wallet-card :balance="$wallet?->availableBalance() ?? 0" :posted="$wallet?->balance ?? 0" :reserved="$wallet?->reserved_points ?? 0"
            :href="route('student.points.index')" />
    </div>
</x-dashboard-layout>
