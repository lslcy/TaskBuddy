@props(['movements', 'detail' => false])

@if ($movements->isNotEmpty())
    <ul class="divide-y divide-warm-line">
        @foreach ($movements as $movement)
            @php
                $time = $movement->created_at->setTimezone(\App\Models\Task::ACADEMIC_TIMEZONE);
                $details = $movement->metadata ?? [];
                $rewardName = $details['reward_name'] ?? $movement->reward?->name;
            @endphp
            <li class="py-3.5">
                <div class="flex flex-wrap items-start gap-3">
                    <span class="icon-tile tone-{{ $movement->type->tone() }}"><x-icon :name="$movement->quantity_delta > 0 ? 'plus' : 'history'" /></span>
                    <div class="min-w-0 flex-1 basis-36">
                        <p class="text-sm font-extrabold wrap-anywhere">{{ $movement->type->label() }} · Compartment {{ $movement->compartment->code }}</p>
                        @if ($rewardName)<p class="mt-0.5 text-sm text-muted wrap-anywhere">{{ $rewardName }}</p>@endif
                        <p class="mt-1 text-xs text-muted wrap-anywhere">
                            {{ ($details['system'] ?? false) ? 'System' : $movement->actor->name }} · <time datetime="{{ $time->toIso8601String() }}">{{ $time->format('M j, Y g:i A') }}</time>
                        </p>
                    </div>
                    @if ($movement->quantity_delta !== 0)
                        <p class="inventory-pill tone-{{ $movement->type->tone() }}">{{ $movement->quantity_delta > 0 ? '+' : '' }}{{ $movement->quantity_delta }}</p>
                    @endif
                </div>
                @if ($detail)
                    <div class="mt-2.5 rounded-xl bg-cream p-3 text-sm">
                        <p class="font-semibold wrap-anywhere">{{ $movement->reason }}</p>
                        <p class="mt-1 text-muted">Recorded stock {{ $movement->stock_before }} → {{ $movement->stock_after }}</p>
                        @if ($movement->type === \App\InventoryMovementType::Configuration && isset($details['before'], $details['after']))
                            <dl class="mt-2 grid gap-2 text-xs sm:grid-cols-2">
                                <div><dt class="font-bold">Assigned reward</dt><dd class="wrap-anywhere">{{ $details['previous_reward_name'] ?? 'Unassigned' }} → {{ $details['reward_name'] ?? 'Unassigned' }}</dd></div>
                                <div><dt class="font-bold">Capacity</dt><dd>{{ $details['before']['capacity'] ?? 'Unset' }} → {{ $details['after']['capacity'] ?? 'Unset' }}</dd></div>
                                <div><dt class="font-bold">Low-stock threshold</dt><dd>{{ $details['before']['low_stock_threshold'] }} → {{ $details['after']['low_stock_threshold'] }}</dd></div>
                                <div><dt class="font-bold">Status</dt><dd>{{ $details['before']['is_enabled'] ? 'Enabled' : 'Disabled' }} → {{ $details['after']['is_enabled'] ? 'Enabled' : 'Disabled' }}</dd></div>
                            </dl>
                        @endif
                    </div>
                @endif
            </li>
        @endforeach
    </ul>
@else
    <x-empty-state title="No inventory movements to display" message="Configuration changes, restocks, and corrections appear here." art="gift" />
@endif
