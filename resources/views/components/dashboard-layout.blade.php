@props(['title'])

@php
    $user = auth()->user();
    $roleLabel = ucfirst($user->role->value);
    $isTeacher = $user->role === \App\UserRole::Teacher;
    $dashboardRoute = $user->role->dashboardRoute();
    $links = [['Dashboard', 'dashboard', $dashboardRoute, $dashboardRoute]];
    if ($isTeacher) {
        $links[] = ['Students', 'users', 'teacher.students.index', 'teacher.students.*'];
        $links[] = ['Tasks', 'tasks', 'teacher.tasks.index', 'teacher.tasks.*'];
        $links[] = ['Approvals', 'approval', 'teacher.approvals.index', 'teacher.approvals.*'];
    } else {
        $links[] = ['My Tasks', 'tasks', 'student.tasks.index', 'student.tasks.*'];
        $links[] = ['My Points', 'star', 'student.points.index', 'student.points.*'];
    }
    $navigation = $isTeacher ? [
        ['Rewards', 'gift'],
        ['History', 'history'],
        ['Dispenser', 'dispenser'],
        ['Settings', 'settings'],
    ] : [
        ['Rewards', 'gift'],
        ['History', 'history'],
        ['Profile', 'profile'],
    ];
@endphp

<x-layout :title="$title">
    <a href="#dashboard-content" class="sr-only focus:not-sr-only focus:absolute focus:z-20 focus:rounded-lg
        focus:bg-white focus:px-4 focus:py-2">Skip to dashboard content</a>

    <div class="min-h-svh lg:grid lg:grid-cols-[15.5rem_minmax(0,1fr)]">
        <aside class="flex flex-col bg-navy px-4 py-4 text-white lg:sticky lg:top-0 lg:h-svh lg:overflow-y-auto lg:px-5 lg:py-7"
            x-data="{ menuOpen: false }">
            <div class="flex items-center justify-between gap-4 lg:px-2">
                <x-brand />
                <button x-cloak type="button" aria-controls="dashboard-navigation"
                    x-bind:aria-expanded="menuOpen"
                    x-bind:aria-label="menuOpen ? 'Close menu' : 'Open menu'"
                    x-on:click="menuOpen = !menuOpen"
                    class="icon-button bg-white/10 hover:bg-white/20 lg:hidden">
                    <x-icon name="menu" />
                </button>
            </div>

            <div id="dashboard-navigation" class="dashboard-menu mt-5 flex grow flex-col gap-5 lg:mt-9"
                x-bind:class="{ 'menu-collapsed': !menuOpen }">
                <nav aria-label="{{ $roleLabel }} navigation">
                    <div class="grid gap-1 sm:grid-cols-2 lg:grid-cols-1">
                        @foreach ($links as [$label, $icon, $destination, $activePattern])
                            <a href="{{ route($destination) }}"
                                @if (request()->routeIs($destination)) aria-current="page"
                                @elseif (request()->routeIs($activePattern)) aria-current="location" @endif
                                @class([
                                    'flex min-h-11 items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-bold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white',
                                    'bg-orange text-navy' => request()->routeIs($activePattern),
                                    'text-white hover:bg-white/10' => ! request()->routeIs($activePattern),
                                ])>
                                <x-icon :name="$icon" />
                                {{ $label }}
                            </a>
                        @endforeach
                    </div>

                    <p class="mt-5 mb-1 px-3 text-xs font-semibold text-slate-300">Coming soon</p>
                    <ul class="grid gap-0.5 sm:grid-cols-2 lg:grid-cols-1">
                        @foreach ($navigation as [$label, $icon])
                            <li class="flex min-h-9 items-center gap-3 rounded-xl px-3 py-2 text-sm text-slate-200" aria-disabled="true">
                                <x-icon :name="$icon" class="text-slate-300" />
                                {{ $label }}
                            </li>
                        @endforeach
                    </ul>
                </nav>

                <form method="POST" action="{{ route('logout') }}" class="mt-auto border-t border-white/15 pt-4">
                    @csrf
                    <button type="submit" class="flex min-h-11 w-full items-center gap-3 rounded-xl px-3 py-2 text-sm
                        font-semibold transition hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-white">
                        <x-icon name="logout" />
                        Logout
                    </button>
                </form>
            </div>
        </aside>

        <main id="dashboard-content" class="mx-auto w-full max-w-7xl px-5 py-6 sm:px-8 sm:py-8 lg:px-10">
            <header class="flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">{{ $title }}</h1>
                <div class="flex min-w-0 items-center gap-2.5 rounded-full border border-warm-line bg-white py-1.5 pr-3.5 pl-1.5 text-sm font-bold">
                    <span aria-hidden="true" class="grid size-8 shrink-0 place-items-center rounded-full bg-orange-soft">
                        {{ str($user->name)->substr(0, 1)->upper() }}
                    </span>
                    <span class="truncate">{{ $user->name }}</span>
                </div>
            </header>

            @if (session('status'))
                <p role="status" class="mt-5 rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-semibold text-green-900">
                    {{ session('status') }}
                </p>
            @endif

            {{ $slot }}
        </main>
    </div>
</x-layout>
