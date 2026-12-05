<x-dashboard-layout title="Redemptions">
    <section class="inventory-shell flex flex-wrap items-center justify-between gap-4" aria-labelledby="monitor-heading">
        <div class="flex min-w-0 items-start gap-3">
            <span class="icon-tile tone-orange"><x-icon name="history" /></span>
            <div>
                <h2 id="monitor-heading" class="text-xl font-extrabold sm:text-2xl">Redemption monitor</h2>
                <p class="mt-1 text-sm text-slate-200">{{ auth()->user()->can('manage-inventory') ? 'Shared dispenser transactions' : 'Transactions for students on your roster' }}</p>
            </div>
        </div>
        <div class="rounded-xl bg-white/10 px-4 py-2.5">
            <p class="text-xs text-slate-200">Points spent on completed redemptions</p>
            <p class="mt-1 font-heading text-xl font-extrabold tabular-nums">{{ $spent }}</p>
        </div>
    </section>

    <section class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4" aria-label="Status totals">
        @foreach (\App\RedemptionStatus::cases() as $option)
            <x-stat-card :label="$option->label()" :value="$counts[$option->value] ?? 0" icon="history" :tone="$option->tone()"
                :href="route('teacher.redemptions.index', ['status' => $option->value])" />
        @endforeach
    </section>

    <div class="mt-5 grid items-start gap-4 xl:grid-cols-[minmax(0,1.65fr)_minmax(0,1fr)]">
        <section class="surface dashboard-panel">
            <h2 class="panel-title">Transaction history</h2>
            <p class="panel-caption">Times shown in Asia/Manila.</p>
            <form action="{{ route('teacher.redemptions.index') }}" method="GET" class="mt-3 flex flex-wrap gap-2">
                <div class="field-shell min-w-0 flex-1 basis-40">
                    <x-icon name="search" />
                    <label for="redemption-search" class="sr-only">Search redemption history</label>
                    <input id="redemption-search" name="search" type="search" maxlength="120" value="{{ $search }}" placeholder="Student, reward, or reference">
                </div>
                <label for="redemption-status" class="sr-only">Transaction status</label>
                <select id="redemption-status" name="status" class="inventory-select">
                    <option value="">All statuses</option>
                    @foreach (\App\RedemptionStatus::cases() as $option)
                        <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->label() }}</option>
                    @endforeach
                </select>
                <x-button type="submit" kind="secondary">Search</x-button>
                @if ($search || $status)<a href="{{ route('teacher.redemptions.index') }}" class="inventory-action">Clear</a>@endif
            </form>
            <x-redemption-list :records="$history" :teacher="true" />
            <div class="mt-4">{{ $history->links() }}</div>
        </section>
        <section class="surface dashboard-panel">
            <h2 class="panel-title">Recent dispensing activity</h2>
            @if ($recent->isEmpty())
                <x-empty-state title="No dispensing activity yet" message="Confirmed machine activity will appear after hardware integration." art="gift" />
            @else
                <x-redemption-list :records="$recent" :teacher="true" />
            @endif
        </section>
    </div>
</x-dashboard-layout>
