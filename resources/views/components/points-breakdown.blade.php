@props(['scoring', 'amount'])

@php
    $seconds = static function (int $microseconds): string {
        $magnitude = abs($microseconds);
        $whole = intdiv($magnitude, 1_000_000);
        $fraction = rtrim(str_pad((string) ($magnitude % 1_000_000), 6, '0', STR_PAD_LEFT), '0');

        return ($microseconds < 0 ? '−' : '').$whole.($fraction === '' ? '' : '.'.$fraction).' s';
    };
    $appliedTime = min($scoring['allowed_microseconds'], max(0, $scoring['elapsed_microseconds']));
@endphp

<details class="mt-3 rounded-xl border border-warm-line bg-white">
    <summary class="cursor-pointer rounded-xl px-4 py-3 text-sm font-bold focus-visible:outline-2 focus-visible:outline-orange">Points calculation breakdown</summary>
    <div class="px-4 pb-4 text-sm">
        <dl class="grid gap-3 sm:grid-cols-2">
            <div><dt class="font-semibold text-muted">Point range</dt><dd>{{ $scoring['minimum_points'] }} to {{ $scoring['maximum_points'] }} points</dd></div>
            <div><dt class="font-semibold text-muted">Time allowed</dt><dd>{{ $seconds($scoring['allowed_microseconds']) }}</dd></div>
            <div><dt class="font-semibold text-muted">Time from assignment to submission</dt><dd>{{ $seconds($scoring['elapsed_microseconds']) }}</dd></div>
            @if ($appliedTime !== $scoring['elapsed_microseconds'])
                <div><dt class="font-semibold text-muted">Time used in the calculation</dt><dd>{{ $seconds($appliedTime) }}</dd></div>
            @endif
        </dl>
        <p class="mt-3 text-muted">Points decrease from the maximum to the minimum over the allowed time. Half points round up.</p>
        <p class="mt-2 font-extrabold">Calculated award: {{ $amount }} points</p>
    </div>
</details>
