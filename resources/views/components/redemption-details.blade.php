@props(['redemption', 'teacher' => false])

<section class="surface dashboard-panel" aria-labelledby="transaction-summary">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="flex min-w-0 items-center gap-3">
            <span class="icon-tile tone-gold"><x-icon name="gift" /></span>
            <h2 id="transaction-summary" class="panel-title wrap-anywhere">{{ $redemption->reward_name_snapshot }}</h2>
        </div>
        <x-redemption-status :status="$redemption->status" />
    </div>
    <dl class="mt-4 grid gap-3 rounded-xl bg-cream p-4 text-sm sm:grid-cols-2">
        @if ($teacher)
            <div><dt class="font-semibold text-muted">Student</dt><dd class="font-bold wrap-anywhere">{{ $redemption->student->name }}</dd></div>
        @endif
        <div><dt class="font-semibold text-muted">Compartment</dt><dd class="font-bold">{{ $redemption->compartment_code_snapshot }}</dd></div>
        <div><dt class="font-semibold text-muted">Reserved price</dt><dd class="font-bold">{{ $redemption->points_cost }} points</dd></div>
        <div><dt class="font-semibold text-muted">Source</dt><dd class="font-bold">{{ ucfirst($redemption->source->value) }}</dd></div>
        <div><dt class="font-semibold text-muted">Reserved in Manila time</dt><dd class="font-bold">{{ $redemption->reserved_at->setTimezone(\App\Models\Task::ACADEMIC_TIMEZONE)->format('M j, Y g:i A') }}</dd></div>
        <div class="sm:col-span-2"><dt class="font-semibold text-muted">Reference</dt><dd class="font-mono text-xs font-bold wrap-anywhere">{{ $redemption->reference }}</dd></div>
    </dl>
</section>

<section class="surface dashboard-panel mt-4" aria-labelledby="transaction-timeline">
    <h2 id="transaction-timeline" class="panel-title">Transaction timeline</h2>
    <p class="panel-caption">Times shown in Asia/Manila.</p>
    <ol class="rfid-history">
        @foreach ($redemption->events->sortBy('id') as $event)
            @php($when = $event->created_at->setTimezone(\App\Models\Task::ACADEMIC_TIMEZONE))
            <li>
                <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                    <p class="text-sm font-bold">{{ $event->new_status->label() }}</p>
                    <time datetime="{{ $when->toIso8601String() }}" class="text-xs text-muted">{{ $when->format('M j, Y g:i A') }}</time>
                </div>
                <p class="mt-0.5 text-xs text-muted wrap-anywhere">{{ $event->actor?->name ?? 'System' }} · {{ ucfirst(str_replace('_', ' ', $event->type)) }}</p>
                @if (isset($event->metadata['reason']))
                    <p class="mt-1 text-sm text-muted wrap-anywhere">{{ $event->metadata['reason'] }}</p>
                @endif
            </li>
        @endforeach
    </ol>
</section>
