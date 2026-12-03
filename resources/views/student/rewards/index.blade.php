<x-dashboard-layout title="Rewards Store" description="See what’s available and what you can afford with your points.">
    <div class="grid gap-4 xl:grid-cols-[minmax(0,1.45fr)_minmax(0,1fr)]">
        <section class="store-hero" aria-labelledby="store-hero-heading">
            <div class="store-hero-copy">
                <span class="icon-tile tone-orange"><x-icon name="gift" /></span>
                <h2 id="store-hero-heading" class="mt-3 text-2xl font-extrabold sm:text-3xl">Find your next reward</h2>
                <p class="panel-caption">Browse the classroom dispenser’s recorded stock. Physical redemption arrives in the next phase.</p>
            </div>
            <img src="{{ asset('images/taskbuddy-reward.svg') }}" alt="" width="320" height="220" class="store-hero-art">
        </section>
        <x-wallet-card :balance="$balance" :href="route('student.points.index')" />
    </div>

    <section class="surface dashboard-panel mt-4 flex flex-wrap items-center gap-3" aria-labelledby="store-rfid-heading">
        <span class="icon-tile tone-blue"><x-icon name="card" /></span>
        <div class="min-w-0 flex-1 basis-40">
            <h2 id="store-rfid-heading" class="font-extrabold">My RFID Card</h2>
            <p class="panel-caption">Physical redemption will require an active card.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <x-rfid-status :status="$cardStatus" />
            @if ($hasPendingCard)<span class="inventory-pill tone-orange">Request pending</span>@endif
            <x-button :href="route('student.rfid.index')" kind="secondary">My Card</x-button>
        </div>
    </section>

    <section class="mt-5" aria-labelledby="browse-rewards">
        <div class="surface dashboard-panel">
            <h2 id="browse-rewards" class="panel-title">Browse rewards</h2>
            <form method="GET" action="{{ route('student.rewards.index') }}" class="mt-3 flex flex-wrap items-end gap-2">
                <div class="min-w-0 flex-1 basis-40">
                    <label for="store-search" class="sr-only">Search available rewards</label>
                    <div class="field-shell">
                        <x-icon name="search" />
                        <input id="store-search" name="search" type="search" maxlength="120" value="{{ $search }}" placeholder="Search rewards">
                    </div>
                </div>
                <label for="store-availability" class="sr-only">Availability</label>
                <select id="store-availability" name="availability" class="inventory-select">
                    <option value="">All listings</option>
                    <option value="in-stock" @selected($filter === 'in-stock')>In stock</option>
                    <option value="affordable" @selected($filter === 'affordable')>Affordable</option>
                    <option value="out-of-stock" @selected($filter === 'out-of-stock')>Out of stock</option>
                </select>
                <x-button type="submit" kind="secondary">Search</x-button>
                @if ($search !== '' || $filter)<a class="inventory-action" href="{{ route('student.rewards.index') }}">Clear</a>@endif
            </form>
        </div>
        @if ($listings->isNotEmpty())
            <ul class="reward-list mt-4">
                @foreach ($listings as $listing)
                    @php
                        $reward = $listing->reward;
                        $status = $listing->stock_quantity === 0 ? 'Out of stock' : ($balance >= $reward->points_cost ? 'Affordable' : 'Insufficient points');
                        $tone = $listing->stock_quantity === 0 ? 'red' : ($balance >= $reward->points_cost ? 'green' : 'gold');
                    @endphp
                    <li class="surface reward-product">
                        <div class="store-product-image"><x-reward-image :reward="$reward" /></div>
                        <div class="min-w-0 grow p-4">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <p class="text-xs font-bold text-muted">Compartment {{ $listing->code }}</p>
                                <span class="inventory-pill tone-{{ $tone }}">{{ $status }}</span>
                            </div>
                            <h3 class="mt-2 text-lg font-extrabold wrap-anywhere">{{ $reward->name }}</h3>
                            <p class="mt-1.5 text-sm leading-relaxed text-muted wrap-anywhere whitespace-pre-line">{{ $reward->description }}</p>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-warm-line p-4">
                            <span class="flex items-center gap-1.5 text-sm font-extrabold"><x-icon name="star" class="size-4.5 text-orange-deep" /> {{ number_format($reward->points_cost) }} points</span>
                            <span class="text-xs font-semibold text-muted">{{ $listing->stock_quantity }} recorded</span>
                        </div>
                    </li>
                @endforeach
            </ul>
        @else
            <x-empty-state class="surface mt-4" :title="$search !== '' || $filter ? 'No rewards match your filters' : 'No rewards available yet'"
                :message="$search !== '' || $filter ? 'Try a different search or availability filter.' : 'Rewards appear here when an active reward is assigned to an enabled compartment.'" art="gift" />
        @endif
    </section>
</x-dashboard-layout>
