@props(['teacher' => false])

@php
    $features = [
        ['Redemption history', 'history', 'purple', 'Review past reward redemptions.'],
    ];
    if ($teacher) {
        $features[] = ['Dispenser monitoring', 'dispenser', 'green', 'View the ESP32 dispenser when device integration is available.'];
    }
@endphp

<section class="mt-7" aria-labelledby="future-features">
    <h2 id="future-features" class="panel-title">Coming soon</h2>
    <ul class="mt-3 grid gap-3 sm:grid-cols-2">
        @foreach ($features as [$name, $icon, $tone, $description])
            <li class="surface future-card">
                <span class="icon-tile tone-{{ $tone }}"><x-icon :name="$icon" /></span>
                <div>
                    <h3>{{ $name }}</h3>
                    <p>{{ $description }}</p>
                </div>
            </li>
        @endforeach
    </ul>
</section>
