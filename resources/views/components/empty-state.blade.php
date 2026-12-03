@props(['title', 'message' => null, 'art' => 'books'])

@php($illustration = $art === 'robot' ? 'taskbuddy-robot.png' : 'taskbuddy-'.$art.'.svg')

<div {{ $attributes->class('empty-state') }}>
    <img src="{{ asset('images/'.$illustration) }}" alt="" width="84" height="66" loading="lazy">
    <h3>{{ $title }}</h3>
    @if ($message)
        <p>{{ $message }}</p>
    @endif
    @if ($slot->isNotEmpty())
        <div class="mt-4">{{ $slot }}</div>
    @endif
</div>
