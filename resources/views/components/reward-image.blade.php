@props(['reward' => null])

@if ($reward?->image_path)
    <img src="{{ route('rewards.image', ['image' => basename($reward->image_path)]) }}" alt="{{ $reward->name }}"
        {{ $attributes->class('reward-image') }} loading="lazy">
@else
    <img src="{{ asset('images/taskbuddy-reward.svg') }}" alt="" width="320" height="220"
        {{ $attributes->class('reward-image reward-image-fallback') }} loading="lazy">
@endif
