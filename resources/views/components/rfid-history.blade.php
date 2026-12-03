@props(['events'])

@if ($events->isNotEmpty())
    <ol class="rfid-history">
        @foreach ($events as $event)
            @php($date = $event->created_at->setTimezone(\App\Models\Task::ACADEMIC_TIMEZONE))
            <li>
                <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                    <p class="text-sm font-bold">{{ $event->type->label() }}</p>
                    <time datetime="{{ $date->toIso8601String() }}" class="text-xs text-muted">{{ $date->format('M j, Y g:i A') }}</time>
                </div>
                <p class="mt-0.5 text-xs text-muted wrap-anywhere">{{ $event->actor->name }}</p>
                @if (($event->metadata['reason'] ?? null) === 'roster_removed')
                    <p class="mt-1 text-sm text-muted">The teacher no longer has the student on their roster.</p>
                @elseif (($event->metadata['reason'] ?? null) === 'another_card_confirmed')
                    <p class="mt-1 text-sm text-muted">The student confirmed another request.</p>
                @endif
            </li>
        @endforeach
    </ol>
@endif
