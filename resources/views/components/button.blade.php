@props(['href' => null, 'kind' => 'primary', 'type' => 'submit', 'icon' => null])

@php($class = 'button-'.$kind)

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($class) }}>
        @if ($icon)<x-icon :name="$icon" class="size-[1.1rem]" />@endif
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->class($class) }}>
        @if ($icon)<x-icon :name="$icon" class="size-[1.1rem]" />@endif
        {{ $slot }}
    </button>
@endif
