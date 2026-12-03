@props(['title', 'icon', 'description' => null])

<section {{ $attributes->class('form-section') }}>
    <div class="form-section-heading">
        <span class="icon-tile tone-orange"><x-icon :name="$icon" /></span>
        <div class="min-w-0">
            <h2>{{ $title }}</h2>
            @if ($description)<p>{{ $description }}</p>@endif
        </div>
    </div>
    <div class="min-w-0">{{ $slot }}</div>
</section>
