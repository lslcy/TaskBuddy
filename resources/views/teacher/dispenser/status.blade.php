@php
    $timezone = \App\Models\Task::ACADEMIC_TIMEZONE;
    $connectionTone = match ($connection) {
        'Online' => 'green',
        'Offline' => 'orange',
        'Disabled' => 'red',
        default => 'blue',
    };
@endphp

<section class="dispenser-overview rounded-3xl border border-warm-line p-4 sm:p-6" aria-labelledby="device-heading">
    <div class="flex min-w-0 items-start gap-3 sm:gap-4">
        <span class="icon-tile tone-orange size-11 sm:size-12"><x-icon name="dispenser" class="size-6" /></span>
        <div class="min-w-0">
            <h2 id="device-heading" class="font-heading text-xl font-extrabold wrap-anywhere sm:text-2xl">{{ $device?->name ?? 'No dispenser registered' }}</h2>
            @if ($device)
                <p class="mt-1 text-sm font-semibold text-muted wrap-anywhere">{{ $device->identifier }}</p>
            @else
                <p class="mt-1 text-sm text-muted">Register the shared dispenser to begin monitoring heartbeats.</p>
            @endif
        </div>
    </div>

    <dl class="mt-5 grid gap-2.5 sm:grid-cols-2 xl:grid-cols-4">
        <div class="dispenser-detail">
            <dt>Network connectivity</dt>
            <dd>
                <span class="inventory-pill gap-1.5 tone-{{ $connectionTone }}">
                    <span class="size-2 shrink-0 rounded-full bg-current" aria-hidden="true"></span>
                    {{ $connection }}
                </span>
            </dd>
            <p class="mt-2 text-xs text-muted">
                @if ($device?->last_seen_at)
                    Last heartbeat
                    <time datetime="{{ $device->last_seen_at->toIso8601String() }}">
                        {{ $device->last_seen_at->setTimezone($timezone)->format('M j, g:i:s A') }}
                    </time>
                @else
                    Awaiting an authenticated heartbeat
                @endif
            </p>
        </div>
        <div class="dispenser-detail">
            <dt>Reported operation</dt>
            <dd>{{ $device?->operational_state?->label() ?? 'Awaiting report' }}</dd>
            @if ($device?->operational_state)
                <p class="mt-2 text-xs text-muted">Last reported by the device</p>
            @endif
        </div>
        <div class="dispenser-detail">
            <dt>Firmware</dt>
            <dd>{{ $device?->firmware_version ?? 'Unreported' }}</dd>
            @if ($device)
                <p class="mt-2 text-xs text-muted">{{ $device->token_hash === null ? 'Credential needed' : 'Credential provisioned' }}</p>
            @endif
        </div>
        <div class="dispenser-detail">
            <dt>Commissioning</dt>
            <dd>{{ $device?->is_commissioned ? 'Recorded as commissioned' : 'Not commissioned' }}</dd>
            <p class="mt-2 text-xs font-semibold text-muted">Physical dispensing unavailable</p>
        </div>
    </dl>
</section>
