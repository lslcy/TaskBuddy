<x-dashboard-layout title="Reward Inventory">
    <x-slot:actions>
        <div class="flex flex-wrap gap-2">
            <x-button :href="route('teacher.rewards.history')" kind="secondary" icon="history">Inventory History</x-button>
            @can('manage-inventory')
                <x-button :href="route('teacher.rewards.create')" icon="plus">Create Reward</x-button>
            @endcan
        </div>
    </x-slot:actions>

    <section class="inventory-shell" aria-labelledby="shared-dispenser">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex min-w-0 items-start gap-3">
                <span class="icon-tile tone-orange"><x-icon name="dispenser" /></span>
                <div>
                    <h2 id="shared-dispenser" class="text-xl font-extrabold sm:text-2xl">Shared reward dispenser</h2>
                    <p class="mt-1 text-sm text-slate-200">Stock is recorded by inventory managers.</p>
                </div>
            </div>
            <span class="inventory-pill tone-gold">Recorded inventory</span>
        </div>

        <div class="inventory-slots mt-5">
            @foreach ($compartments as $compartment)
                @php($reward = $compartment->reward)
                <article class="inventory-slot">
                    <header class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="flex items-center gap-2 text-sm font-extrabold">
                            <span class="inventory-slot-code" aria-hidden="true">{{ $compartment->code }}</span>
                            <span>Compartment {{ $compartment->code }}</span>
                        </h3>
                        <span class="inventory-pill tone-{{ $compartment->is_enabled ? 'green' : 'blue' }}">{{ $compartment->is_enabled ? 'Enabled' : 'Disabled' }}</span>
                    </header>

                    <div class="inventory-slot-image mt-3">
                        <x-reward-image :reward="$reward" />
                    </div>
                    <div class="mt-3">
                        <p class="font-extrabold wrap-anywhere">{{ $reward?->name ?? 'Unassigned' }}</p>
                        @if ($reward)
                            <p class="mt-0.5 text-sm text-muted">{{ number_format($reward->points_cost) }} points{{ $reward->is_active ? '' : ' · Inactive reward' }}</p>
                        @else
                            <p class="mt-0.5 text-sm text-muted">No reward assigned</p>
                        @endif
                    </div>

                    <div class="mt-auto border-t border-warm-line pt-3">
                        <p class="flex flex-wrap justify-between gap-1 text-xs text-muted">
                            <span>Recorded stock</span>
                            <strong class="text-navy">{{ $compartment->stock_quantity }} / {{ $compartment->capacity ?? 'Unset' }}</strong>
                        </p>
                        @if ($compartment->capacity)
                            <progress class="progress-track mt-2" value="{{ $compartment->stock_quantity }}" max="{{ $compartment->capacity }}"
                                aria-label="Compartment {{ $compartment->code }} stock"></progress>
                            <p class="mt-2 text-xs text-muted">{{ $compartment->reserved_quantity }} reserved · {{ $compartment->availableQuantity() }} available</p>
                        @endif
                        @if ($compartment->isLowStock())
                            <span class="inventory-pill tone-orange mt-2">Low stock</span>
                        @elseif ($compartment->is_enabled && $compartment->stock_quantity === 0)
                            <span class="inventory-pill tone-red mt-2">Out of stock</span>
                        @endif
                    </div>

                    @can('manage-inventory')
                        <div class="flex flex-wrap gap-2">
                            <a class="inventory-action" href="{{ route('teacher.rewards.compartments.edit', $compartment->code) }}"
                                aria-label="Configure compartment {{ $compartment->code }}">Configure</a>
                            @if ($reward && $compartment->capacity)
                                <a class="inventory-action" href="{{ route('teacher.rewards.compartments.stock', $compartment->code) }}"
                                    aria-label="Record stock for compartment {{ $compartment->code }}">Record stock</a>
                            @endif
                        </div>
                    @endcan
                </article>
            @endforeach
        </div>
        @cannot('manage-inventory')
            <p class="mt-4 text-xs text-slate-200">This account has read-only inventory access.</p>
        @endcannot
    </section>

    <section class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-5" aria-label="Inventory totals">
        <x-stat-card label="Reward types" :value="$stats['rewards']" icon="gift" />
        <x-stat-card label="Recorded stock" :value="$stats['stock']" icon="dispenser" tone="blue" />
        <x-stat-card label="Enabled compartments" :value="$stats['enabled']" icon="approval" tone="green" />
        <x-stat-card label="Low stock" :value="$stats['low']" icon="history" tone="gold" />
        <x-stat-card label="Out of stock" :value="$stats['empty']" icon="lock" tone="red" />
    </section>

    <div class="mt-5 grid items-start gap-4 xl:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)]">
        <section class="surface dashboard-panel" aria-labelledby="reward-catalog">
            <h2 id="reward-catalog" class="panel-title">Reward catalog</h2>
            <form method="GET" action="{{ route('teacher.rewards.index') }}" class="mt-3 flex flex-wrap items-end gap-2">
                <div class="min-w-0 flex-1 basis-36">
                    <label for="reward-search" class="sr-only">Search rewards</label>
                    <div class="field-shell">
                        <x-icon name="search" />
                        <input id="reward-search" name="search" type="search" maxlength="120" value="{{ $search }}" placeholder="Search rewards">
                    </div>
                </div>
                <label for="reward-status" class="sr-only">Reward status</label>
                <select id="reward-status" name="status" class="inventory-select">
                    <option value="">All statuses</option>
                    <option value="active" @selected($status === 'active')>Active</option>
                    <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                </select>
                <x-button type="submit" kind="secondary">Search</x-button>
                @if ($search !== '' || $status)<a class="inventory-action" href="{{ route('teacher.rewards.index') }}">Clear</a>@endif
            </form>
            @if ($rewards->isNotEmpty())
                <ul class="mt-3 divide-y divide-warm-line">
                    @foreach ($rewards as $reward)
                        <li class="flex flex-wrap items-center gap-x-3 gap-y-2 py-3">
                            <span class="inventory-thumbnail"><x-reward-image :reward="$reward" /></span>
                            <div class="min-w-0 flex-1 basis-36">
                                <h3 class="text-sm font-extrabold wrap-anywhere">{{ $reward->name }}</h3>
                                <p class="mt-0.5 text-xs text-muted">{{ number_format($reward->points_cost) }} points · {{ $reward->compartments_count }} {{ str('slot')->plural($reward->compartments_count) }}</p>
                            </div>
                            <span class="inventory-pill tone-{{ $reward->is_active ? 'green' : 'blue' }}">{{ $reward->is_active ? 'Active' : 'Inactive' }}</span>
                            @can('manage-inventory')
                                <a href="{{ route('teacher.rewards.edit', $reward) }}" class="inventory-action" aria-label="Edit {{ $reward->name }}">Edit</a>
                            @endcan
                        </li>
                    @endforeach
                </ul>
            @else
                <x-empty-state title="No rewards to display" message="Configured rewards matching your filters appear here." art="gift" />
            @endif
            {{ $rewards->links() }}
        </section>
        <section class="surface dashboard-panel" aria-labelledby="recent-movements">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="recent-movements" class="panel-title">Recent activity</h2>
                <a href="{{ route('teacher.rewards.history') }}" class="text-sm font-bold text-[#963d0c] hover:underline">All movements</a>
            </div>
            <x-inventory-activity :movements="$recent" />
        </section>
    </div>
</x-dashboard-layout>
