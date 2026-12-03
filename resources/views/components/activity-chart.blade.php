@props(['title', 'series', 'unit', 'empty', 'showZeros' => false, 'description' => null])

@php
    $values = array_column($series, 'value');
    $maximum = max([1, ...$values]);
@endphp

<section {{ $attributes->class('surface dashboard-panel') }}>
    <h2 class="panel-title">{{ $title }}</h2>
    @if ($description)<p class="panel-caption">{{ $description }}</p>@endif
    @if ($series === [] || (! $showZeros && array_sum($values) === 0))
        <x-empty-state :title="$empty" class="chart-empty" />
    @else
        <ol class="activity-bars" aria-label="{{ $title }}">
            @foreach ($series as $entry)
                <li class="activity-column" aria-label="{{ $entry['detail'] }}: {{ $entry['value'] }} {{ $unit }}">
                    <div class="activity-track" aria-hidden="true">
                        <span class="activity-fill" style="--bar: {{ $entry['value'] / $maximum * 100 }}%"></span>
                    </div>
                    <strong aria-hidden="true">{{ $entry['value'] }}</strong>
                    <span aria-hidden="true" class="activity-label">{{ $entry['label'] }}</span>
                </li>
            @endforeach
        </ol>
    @endif
</section>
