@props(['name'])

<svg {{ $attributes->class('size-5 shrink-0') }} viewBox="0 0 24 24" fill="none"
    stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"
    aria-hidden="true" focusable="false">
    @switch($name)
        @case('star')
            <path d="m12 3 2.8 5.7 6.3.9-4.6 4.5 1.1 6.3-5.6-3-5.6 3 1.1-6.3-4.6-4.5 6.3-.9L12 3Z" />
            @break
        @case('mail')
            <rect x="3" y="5" width="18" height="14" rx="2" />
            <path d="m3 7 9 6 9-6" />
            @break
        @case('lock')
            <rect x="5" y="10" width="14" height="11" rx="2" />
            <path d="M8 10V7a4 4 0 1 1 8 0v3m-4 5v2" />
            @break
        @case('eye')
            <path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6-10-6-10-6Z" />
            <circle cx="12" cy="12" r="2.5" />
            @break
        @case('eye-off')
            <path d="m3 3 18 18M10 6.2A11 11 0 0 1 12 6c6.5 0 10 6 10 6a16 16 0 0 1-2.3 2.8M6.3 7.8A16 16 0 0 0 2 12s3.5 6 10 6c1.6 0 3-.4 4.2-.9" />
            @break
        @case('teacher')
            <rect x="3" y="4" width="18" height="13" rx="2" />
            <path d="M8 21h8m-4-4v4M8 12l2-2 2 2 4-4" />
            @break
        @case('student')
            <path d="m2 9 10-5 10 5-10 5L2 9Zm4 2v5c3.5 2.7 8.5 2.7 12 0v-5m4-2v5" />
            @break
        @case('dashboard')
            <path d="m3 10 9-7 9 7v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-9Z" />
            <path d="M9 21v-7h6v7" />
            @break
        @case('users')
            <circle cx="9" cy="8" r="3" />
            <path d="M3 20v-2a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v2m2-15a3 3 0 0 1 0 6m1 3a4 4 0 0 1 3 4v2" />
            @break
        @case('tasks')
            <rect x="5" y="5" width="14" height="16" rx="2" />
            <path d="M9 5V3h6v2m-6 6h6m-6 4h6" />
            @break
        @case('approval')
            <path d="M20 12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h9m-6 8 3 3 8-9" />
            @break
        @case('gift')
            <path d="M4 10h16v11H4zM3 7h18v3H3zm9 0v14" />
            <path d="M12 7C8 7 6 6 6 4.5a2 2 0 0 1 2-2c2 0 4 4.5 4 4.5Zm0 0c4 0 6-1 6-2.5a2 2 0 0 0-2-2c-2 0-4 4.5-4 4.5Z" />
            @break
        @case('history')
            <circle cx="12" cy="12" r="9" />
            <path d="M12 7v5l3 2" />
            @break
        @case('dispenser')
            <rect x="5" y="3" width="14" height="18" rx="2" />
            <path d="M5 14h14M9 17h6M9 7h6" />
            @break
        @case('settings')
            <path d="M4 7h5m4 0h7M4 12h9m4 0h3M4 17h2m4 0h10M9 5v4m8 1v4m-7 1v4" />
            @break
        @case('profile')
            <circle cx="12" cy="8" r="4" />
            <path d="M4 21v-2a5 5 0 0 1 5-5h6a5 5 0 0 1 5 5v2" />
            @break
        @case('logout')
            <path d="M10 4H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h5m5-12 4 4-4 4m-7-4h11" />
            @break
        @case('menu')
            <path d="M4 6h16M4 12h16M4 18h16" />
            @break
        @case('close')
            <path d="m6 6 12 12M18 6 6 18" />
            @break
        @case('chevron-right')
            <path d="m9 6 6 6-6 6" />
            @break
        @case('plus')
            <path d="M12 4v16M4 12h16" />
            @break
        @case('calendar')
            <rect x="3" y="5" width="18" height="16" rx="2" />
            <path d="M8 3v4m8-4v4M3 10h18m-12 5h2m3 0h1" />
            @break
        @case('card')
            <rect x="3" y="6" width="18" height="12" rx="2" />
            <path d="M3 10h18m-14 4h4" />
            @break
        @case('search')
            <circle cx="10.5" cy="10.5" r="5.5" />
            <path d="m15 15 5 5" />
            @break
        @case('book')
            <path d="M12 6c-3-2-6-2-9-1v14c3-1 6-1 9 1 3-2 6-2 9-1V5c-3-1-6-1-9 1Zm0 0v14" />
            @break
        @case('science')
            <path d="M9 3h6m-5 0v7l-5.8 8.2A1.8 1.8 0 0 0 5.7 21h12.6a1.8 1.8 0 0 0 1.5-2.8L14 10V3m-6 13h8" />
            @break
        @case('math')
            <rect x="5" y="3" width="14" height="18" rx="2" />
            <path d="M8 7h8m-8 5h2m4 0h2m-8 5h2m4 0h2" />
            @break
        @case('write')
            <path d="m4 16 11-11 4 4L8 20H4v-4Zm9-9 4 4m-9 9h12" />
            @break
        @case('upload')
            <path d="M12 16V4m-4 4 4-4 4 4M4 15v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3" />
            @break
        @case('download')
            <path d="M12 4v12m-4-4 4 4 4-4M4 17v2a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-2" />
            @break
        @case('file')
            <path d="M7 3h7l5 5v11a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Zm7 0v6h5M8 13h8m-8 4h5" />
            @break
    @endswitch
</svg>
