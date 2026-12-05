@props(['title', 'section' => null])

<header class="page-header">
    <nav aria-label="Breadcrumb" class="breadcrumbs">
        <a href="{{ route(auth()->user()->role->dashboardRoute()) }}">Workspace</a>
        <x-icon name="chevron-right" class="size-3.5" />
        @if ($section)
            <a href="{{ route($section[1]) }}">{{ $section[0] }}</a>
            <x-icon name="chevron-right" class="size-3.5" />
        @endif
        <span aria-current="page">{{ $title }}</span>
    </nav>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <h1 class="min-w-0">{{ $title }}</h1>
        {{ $actions ?? '' }}
    </div>
</header>
