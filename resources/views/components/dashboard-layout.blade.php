@props(['title'])

@php
    $user = auth()->user();
    $isTeacher = $user->role === \App\UserRole::Teacher;
    $roleLabel = ucfirst($user->role->value);
    $dashboardRoute = $user->role->dashboardRoute();
    $links = [['Dashboard', 'dashboard', $dashboardRoute, $dashboardRoute]];
    $links = array_merge($links, $isTeacher ? [
        ['Students', 'users', 'teacher.students.index', 'teacher.students.*'],
        ['Tasks', 'tasks', 'teacher.tasks.index', 'teacher.tasks.*'],
        ['Approvals', 'approval', 'teacher.approvals.index', 'teacher.approvals.*'],
        ['RFID Management', 'card', 'teacher.rfid.index', 'teacher.rfid.*'],
        ['Reward Inventory', 'gift', 'teacher.rewards.index', 'teacher.rewards.*'],
        ['Redemptions', 'history', 'teacher.redemptions.index', 'teacher.redemptions.*'],
    ] : [
        ['My Tasks', 'tasks', 'student.tasks.index', 'student.tasks.*'],
        ['My Points', 'star', 'student.points.index', 'student.points.*'],
        ['My RFID Card', 'card', 'student.rfid.index', 'student.rfid.*'],
        ['Rewards Store', 'gift', 'student.rewards.index', 'student.rewards.*'],
        ['My Redemptions', 'history', 'student.redemptions.index', 'student.redemptions.*'],
    ]);
    if ($isTeacher && $user->can('manage-inventory')) {
        $links[] = ['Dispenser', 'dispenser', 'teacher.dispenser.index', 'teacher.dispenser.*'];
    }
    $futureLinks = $isTeacher ? [
        ['Settings', 'settings'],
    ] : [
        ['Profile', 'profile'],
    ];
    $section = null;
    foreach ($links as [$label, $icon, $destination, $pattern]) {
        if (request()->routeIs($pattern) && ! request()->routeIs($destination)) {
            $section = [$label, $destination];
            break;
        }
    }
@endphp

<x-layout :title="$title">
    <a href="#dashboard-content" class="sr-only focus:not-sr-only focus:absolute focus:z-30 focus:rounded-lg
        focus:bg-white focus:px-4 focus:py-2">Skip to dashboard content</a>

    <div class="workspace min-h-svh lg:grid lg:grid-cols-[14rem_minmax(0,1fr)] xl:grid-cols-[15.5rem_minmax(0,1fr)]">
        <aside class="workspace-sidebar flex flex-col px-4 py-3.5 lg:sticky lg:top-0 lg:h-svh lg:overflow-y-auto lg:px-4 lg:py-7 xl:px-5"
            x-data="{ menuOpen: false }" x-on:keydown.escape="if (menuOpen) { menuOpen = false; $refs.menu.focus() }">
            <div class="flex min-w-0 items-center justify-between gap-4 lg:px-2">
                <x-brand />
                <button x-cloak x-ref="menu" type="button" aria-controls="dashboard-navigation"
                    x-bind:aria-expanded="menuOpen" x-bind:aria-label="menuOpen ? 'Close menu' : 'Open menu'"
                    x-on:click="menuOpen = !menuOpen" class="icon-button bg-white/10 hover:bg-white/20 lg:hidden">
                    <x-icon name="menu" />
                </button>
            </div>

            <div id="dashboard-navigation" class="dashboard-menu mt-3 grow lg:mt-9 lg:flex lg:flex-col" x-bind:class="{ 'menu-collapsed': !menuOpen }">
                <div class="dashboard-menu-inner flex grow flex-col gap-5">
                    <nav aria-label="{{ $roleLabel }} navigation">
                        <p class="nav-label mb-2">{{ $roleLabel }} workspace</p>
                        <div class="grid gap-1 sm:grid-cols-2 lg:grid-cols-1">
                            @foreach ($links as [$label, $icon, $destination, $pattern])
                                <a href="{{ route($destination) }}"
                                    @if (request()->routeIs($destination)) aria-current="page"
                                    @elseif (request()->routeIs($pattern)) aria-current="location" @endif
                                    @class(['side-link', 'side-link-active' => request()->routeIs($pattern)])>
                                    <x-icon :name="$icon" />
                                    {{ $label }}
                                </a>
                            @endforeach
                        </div>

                        <p class="nav-label mt-5 mb-1 border-t sidebar-divider pt-4">Coming soon</p>
                        <ul class="grid gap-0.5 sm:grid-cols-2 lg:grid-cols-1">
                            @foreach ($futureLinks as [$label, $icon])
                                <li class="side-muted" aria-disabled="true">
                                    <x-icon :name="$icon" class="size-4.5" /> {{ $label }}
                                </li>
                            @endforeach
                        </ul>
                    </nav>

                    <div class="sidebar-divider mt-auto border-t pt-4">
                        <div class="flex min-w-0 items-center gap-3 rounded-xl bg-white/8 px-3 py-2.5">
                            <span aria-hidden="true" class="grid size-9 shrink-0 place-items-center rounded-xl bg-peach font-heading font-extrabold text-navy">
                                {{ str($user->name)->substr(0, 1)->upper() }}
                            </span>
                            <div class="min-w-0">
                                <p class="truncate text-sm font-bold">{{ $user->name }}</p>
                                <p class="text-xs text-slate-300">{{ $roleLabel }}</p>
                            </div>
                        </div>
                        <form method="POST" action="{{ route('logout') }}" class="mt-1">
                            @csrf
                            <button type="submit" class="side-link w-full text-left">
                                <x-icon name="logout" /> Logout
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </aside>

        <main id="dashboard-content" class="mx-auto w-full min-w-0 max-w-7xl px-4 pt-5 pb-10 sm:px-7 sm:pt-7 lg:px-6 xl:px-9">
            <x-page-header :title="$title" :section="$section">
                <x-slot:actions>{{ $actions ?? '' }}</x-slot:actions>
            </x-page-header>
            @if (session('status'))
                <x-notification :message="session('status')" />
            @endif
            {{ $slot }}
        </main>
    </div>
</x-layout>
