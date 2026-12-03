@props(['label', 'value', 'icon', 'tone' => 'orange', 'href' => null])

@php($tag = $href ? 'a' : 'article')

<{{ $tag }} @if ($href) href="{{ $href }}" @endif class="stat-card @if ($href) stat-card-link @endif">
    <span class="icon-tile tone-{{ $tone }}"><x-icon :name="$icon" /></span>
    <div class="min-w-0">
        <p class="stat-value">{{ preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', (string) $value) }}</p>
        <p class="stat-label">{{ $label }}</p>
    </div>
    @if ($href)<x-icon name="chevron-right" class="stat-chevron size-4" />@endif
</{{ $tag }}>
