<x-dashboard-layout title="Dispenser">
    @php
        $timezone = \App\Models\Task::ACADEMIC_TIMEZONE;
    @endphp

    <x-slot:actions>
        <x-button :href="route('teacher.dispenser.index')" kind="secondary" icon="history">Refresh status</x-button>
    </x-slot:actions>

    <div x-data="dispenserMonitor" data-status-url="{{ route('teacher.dispenser.status', absolute: false) }}">
        <div x-ref="overview" aria-live="polite">
            @include('teacher.dispenser.status')
        </div>
        <p x-cloak x-show="stale" class="mt-2 text-sm font-semibold text-orange-800" role="status">
            Live updates are delayed. Use Refresh status to try again.
        </p>
    </div>

    <div class="mt-5 grid items-start gap-4 xl:grid-cols-[minmax(0,1.75fr)_minmax(0,1fr)]">
        <section class="surface dashboard-panel" aria-labelledby="compartment-heading">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="compartment-heading" class="panel-title">Compartment inventory</h2>
                    <p class="mt-1 text-sm text-muted">Recorded stock and reservation holds</p>
                </div>
                <x-button :href="route('teacher.rewards.index')" icon="gift">Manage inventory</x-button>
            </div>

            <div class="dispenser-machine mt-5">
                <div class="dispenser-machine-top" aria-hidden="true">
                    <x-icon name="star" class="size-4.5" />
                    <span>TaskBuddy</span>
                </div>
                <div class="dispenser-machine-grid">
                    @foreach ($compartments as $compartment)
                        @php
                            $capacity = $compartment->capacity;
                            $quantity = $compartment->stock_quantity;
                            $held = $compartment->reserved_quantity;
                            $plainStock = $capacity ? min(100, round($quantity * 100 / $capacity)) : 0;
                            $reservedStock = $capacity ? min($plainStock, round($held * 100 / $capacity)) : 0;
                        @endphp
                        <article class="dispenser-compartment" aria-label="Compartment {{ $compartment->code }}">
                            <div class="flex items-center justify-between gap-1">
                                <span class="dispenser-letter">{{ $compartment->code }}</span>
                                <span class="text-xs font-bold {{ $compartment->is_enabled ? 'text-green-800' : 'text-muted' }}">
                                    {{ $compartment->is_enabled ? 'Enabled' : 'Disabled' }}
                                </span>
                            </div>
                            <h3 class="mt-3 text-sm font-extrabold wrap-anywhere">{{ $compartment->reward?->name ?? 'Unassigned' }}</h3>
                            @if ($capacity)
                                <div class="dispenser-stock-track mt-2.5" aria-hidden="true">
                                    <span style="width: {{ $plainStock }}%"></span>
                                    <span class="dispenser-stock-held" style="width: {{ $reservedStock }}%"></span>
                                </div>
                            @endif
                            <p class="mt-2 text-xs font-semibold text-muted">
                                {{ $quantity }}{{ $capacity ? ' / '.$capacity : '' }} in stock
                                @if ($held) <span class="block">{{ $held }} held</span> @endif
                            </p>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="surface dashboard-panel" aria-labelledby="review-heading">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="review-heading" class="panel-title">Needs review</h2>
                <span class="inventory-pill tone-orange">{{ $reviewCount }}</span>
            </div>
            @if ($reviewQueue->isEmpty())
                <p class="mt-3 text-sm text-muted">No redemption transactions are awaiting review.</p>
            @else
                <ul class="mt-3 divide-y divide-warm-line">
                    @foreach ($reviewQueue as $transaction)
                        <li class="py-2.5">
                            <a class="group block rounded-md" href="{{ route('teacher.redemptions.show', $transaction->reference) }}">
                                <span class="block text-sm font-extrabold wrap-anywhere group-hover:underline">{{ $transaction->reward_name_snapshot }}</span>
                                <span class="text-xs text-muted">Compartment {{ $transaction->compartment_code_snapshot }} · {{ $transaction->updated_at->setTimezone($timezone)->format('M j, g:i A') }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
                <x-button :href="route('teacher.redemptions.index', ['status' => 'needs_review'])" kind="secondary" class="mt-2">Review transactions</x-button>
            @endif
        </section>
    </div>

    <section class="surface dashboard-panel mt-5" aria-labelledby="activity-heading">
        <h2 id="activity-heading" class="panel-title">Device activity</h2>
        @if ($events->isEmpty())
            <p class="mt-3 text-sm text-muted">Device events will appear here after registration.</p>
        @else
            <ol class="dispenser-timeline mt-4">
                @foreach ($events as $event)
                    <li class="flex flex-wrap justify-between gap-1.5 py-2">
                        <div>
                            <p class="text-sm font-semibold">{{ $event->type->label() }}</p>
                            @if ($event->type === \App\DeviceEventType::StateChanged && isset($event->metadata['state']))
                                <p class="mt-0.5 text-xs text-muted">{{ ucfirst($event->metadata['state']) }}</p>
                            @endif
                        </div>
                        <time class="text-xs text-muted sm:text-sm" datetime="{{ $event->created_at->toIso8601String() }}">
                            {{ $event->created_at->setTimezone($timezone)->format('M j, g:i:s A') }}
                        </time>
                    </li>
                @endforeach
            </ol>
        @endif
    </section>
</x-dashboard-layout>
