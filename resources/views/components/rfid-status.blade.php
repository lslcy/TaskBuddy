@props(['status' => null])

<span class="rfid-status tone-{{ $status?->tone() ?? 'blue' }}">
    <span aria-hidden="true" class="size-1.5 shrink-0 rounded-full bg-current"></span>
    {{ $status?->label() ?? 'No active card' }}
</span>
