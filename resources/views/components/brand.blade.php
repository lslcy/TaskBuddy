@props(['tagline' => false, 'stacked' => false])

<div {{ $attributes->class([
    'flex items-center',
    'flex-col gap-2 text-center' => $stacked,
    'gap-3' => ! $stacked,
]) }}>
    <img src="{{ asset('images/taskbuddy-logo.png') }}" alt="" width="56" height="56"
        @class(['-m-2 shrink-0 object-contain', 'size-20' => $stacked, 'size-14' => ! $stacked])>
    <div>
        @if ($stacked)
            <h1 class="text-3xl leading-tight font-extrabold tracking-tight sm:text-4xl">TaskBuddy</h1>
        @else
            <span class="block font-heading text-xl leading-6 font-extrabold tracking-tight">TaskBuddy</span>
        @endif
        @if ($tagline)
            <p class="text-sm font-medium text-muted">Complete. Earn. Redeem.</p>
        @endif
    </div>
</div>
