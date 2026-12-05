<x-dashboard-layout title="Reserve Reward">
    <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1.45fr)_minmax(0,1fr)]">
        <section class="surface dashboard-panel">
            <div class="grid items-center gap-4 sm:grid-cols-[minmax(0,9rem)_minmax(0,1fr)]">
                <div class="store-product-image"><x-reward-image :reward="$listing->reward" /></div>
                <div class="min-w-0">
                    <p class="text-xs font-semibold text-muted">Compartment {{ $listing->code }} · {{ $listing->availableQuantity() }} available</p>
                    <h2 class="panel-title mt-1 wrap-anywhere">{{ $listing->reward->name }}</h2>
                    <p class="panel-caption wrap-anywhere">{{ $listing->reward->description }}</p>
                    <p class="mt-2 flex items-center gap-1.5 text-lg font-extrabold"><x-icon name="star" /> {{ $listing->reward->points_cost }} points</p>
                </div>
            </div>
            @if ($errors->any())
                <p role="alert" class="inventory-error rounded-lg bg-red-50 p-3">{{ $errors->first() }}</p>
            @endif
            <div class="mt-4 flex flex-wrap gap-2 border-t border-warm-line pt-4">
                @if ($active)
                    <p class="w-full text-sm font-semibold">Your account already has an unresolved redemption.</p>
                    <x-button :href="route('student.redemptions.show', $active->reference)">View reservation</x-button>
                @elseif (! $hasCard)
                    <p class="w-full text-sm font-semibold">Confirm an active RFID card before reserving a reward.</p>
                    <x-button :href="route('student.rfid.index')">My RFID Card</x-button>
                @elseif ($listing->availableQuantity() < 1)
                    <p class="w-full text-sm font-semibold">There are no items available to reserve.</p>
                @elseif (($wallet?->availableBalance() ?? 0) < $listing->reward->points_cost)
                    <p class="w-full text-sm font-semibold">You do not have enough available points.</p>
                @else
                    <x-rfid-confirmation id="reserve-reward" :action="route('student.redemptions.store', $listing->code)"
                        label="Review Reservation" title="Reserve one item?" icon="gift"
                        :message="'This holds '.$listing->reward->points_cost.' points and one item. Physical collection will be available after ESP32 integration.'"
                        confirm-label="Confirm Reservation">
                        <input type="hidden" name="confirmation" value="{{ $confirmation }}">
                    </x-rfid-confirmation>
                @endif
                <x-button :href="route('student.rewards.index')" kind="secondary">Back to store</x-button>
            </div>
        </section>
        <x-wallet-card :balance="$wallet?->availableBalance() ?? 0" :posted="$wallet?->balance ?? 0" :reserved="$wallet?->reserved_points ?? 0" />
    </div>
</x-dashboard-layout>
