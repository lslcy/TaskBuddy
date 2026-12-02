@props(['sections'])

@php($firstName = str(auth()->user()->name)->before(' '))

<section aria-labelledby="dashboard-greeting"
    class="dashboard-hero relative isolate mt-6 flex min-h-48 items-center overflow-hidden rounded-3xl border border-warm-line px-6 py-8 sm:min-h-56 sm:px-9">
    <div class="relative z-10 min-w-0 sm:max-w-[65%]">
        <h2 id="dashboard-greeting" class="text-3xl font-extrabold tracking-tight wrap-break-word sm:text-4xl">
            Welcome back, {{ $firstName }}!
        </h2>
        <p class="mt-2 max-w-md text-muted">{{ $slot }}</p>
    </div>
    <img src="{{ asset('images/taskbuddy-robot.png') }}" alt="" width="1254" height="1254"
        class="pointer-events-none absolute right-0 bottom-2 hidden h-[93%] w-auto object-contain sm:block md:right-4 lg:right-6">
</section>

{{ $summary ?? '' }}

<section class="mt-8" aria-labelledby="upcoming-features">
    <h2 id="upcoming-features" class="text-xl font-extrabold tracking-tight">Coming soon</h2>
    <div class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($sections as [$heading, $icon, $description])
            <article class="rounded-2xl border border-warm-line bg-white p-5 shadow-xs">
                <span class="grid size-10 place-items-center rounded-xl bg-orange-soft text-navy">
                    <x-icon :name="$icon" />
                </span>
                <h3 class="mt-3 font-bold">{{ $heading }}</h3>
                <p class="mt-1 text-sm leading-relaxed text-muted">{{ $description }}</p>
            </article>
        @endforeach
    </div>
</section>
