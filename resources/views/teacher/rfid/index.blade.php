<x-dashboard-layout title="RFID Management" description="Request cards for your roster and track student confirmations.">
    <x-slot:actions>
        <x-button :href="route('teacher.rfid.create')" icon="plus">Register Card</x-button>
    </x-slot:actions>

    <section class="rfid-hero">
        <div class="rfid-hero-copy">
            <span class="icon-tile tone-orange"><x-icon name="card" /></span>
            <h2 class="mt-3 text-2xl font-extrabold sm:text-3xl">Cards for your classroom</h2>
            <p class="panel-caption">Enter a card’s UID to request registration. A student confirms the request before the card becomes active.</p>
            <p class="mt-2 text-xs font-semibold text-navy-soft">Automatic reader scanning is coming in a later phase.</p>
        </div>
        <img src="{{ asset('images/taskbuddy-rfid.svg') }}" alt="" width="320" height="226" class="rfid-hero-art">
    </section>

    <section class="mt-5 grid grid-cols-2 gap-3 xl:grid-cols-4" aria-label="Card totals across your roster">
        <x-stat-card label="Registered cards" :value="$counts['registered']" icon="card" tone="blue" />
        <x-stat-card label="Active" :value="$counts['active']" icon="approval" tone="green" :href="route('teacher.rfid.index', ['status' => 'active'])" />
        <x-stat-card label="Pending" :value="$counts['pending']" icon="history" :href="route('teacher.rfid.index', ['status' => 'pending'])" />
        <x-stat-card label="Revoked" :value="$counts['revoked']" icon="lock" tone="red" :href="route('teacher.rfid.index', ['status' => 'revoked'])" />
    </section>

    <section class="surface dashboard-panel mt-5" aria-labelledby="card-search">
        <h2 id="card-search" class="panel-title">Find students or cards</h2>
        <form class="mt-3 flex flex-wrap items-end gap-2" method="GET" action="{{ route('teacher.rfid.index') }}">
            <div class="min-w-0 flex-1 basis-44">
                <label for="rfid-search" class="sr-only">Search by student name, student number, or UID</label>
                <div class="field-shell">
                    <x-icon name="search" />
                    <input id="rfid-search" name="search" type="search" maxlength="100" value="{{ $search }}" placeholder="Name, number, or UID">
                </div>
            </div>
            <label for="rfid-status" class="sr-only">Card status</label>
            <select id="rfid-status" name="status" class="min-h-12 max-w-full rounded-xl border border-warm-line bg-white px-3 text-sm font-bold">
                <option value="">All card statuses</option>
                @foreach (\App\RfidCardStatus::cases() as $option)
                    <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->label() }}</option>
                @endforeach
            </select>
            <x-button type="submit" kind="secondary">Search</x-button>
            @if ($search !== '' || $status)
                <x-button :href="route('teacher.rfid.index')" kind="secondary">Clear</x-button>
            @endif
        </form>
    </section>

    <div class="mt-5 grid items-start gap-4 xl:grid-cols-2">
        <section class="surface dashboard-panel" aria-labelledby="rfid-roster">
            <h2 id="rfid-roster" class="panel-title">Roster students</h2>
            <p class="panel-caption">{{ $students->total() }} {{ str('student')->plural($students->total()) }}</p>
            @if ($students->isNotEmpty())
                <ul class="mt-3 divide-y divide-warm-line">
                    @foreach ($students as $student)
                        <li class="flex flex-wrap items-center gap-2.5 py-3">
                            <x-avatar :name="$student->name" />
                            <div class="min-w-0 grow basis-36">
                                <p class="text-sm font-bold wrap-anywhere">{{ $student->name }}</p>
                                <p class="text-xs text-muted wrap-anywhere">{{ $student->studentProfile?->student_number ?? 'Student number unavailable' }}</p>
                                <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                    <x-rfid-status :status="$student->activeRfidCard?->status" />
                                    @if ($student->pending_cards_count)
                                        <span class="rfid-status tone-orange">{{ $student->pending_cards_count }} pending</span>
                                    @endif
                                </div>
                            </div>
                            <x-button :href="route('teacher.rfid.create', ['student' => $student->id])" kind="secondary">
                                {{ $student->activeRfidCard ? 'Request replacement' : 'Register card' }}
                            </x-button>
                        </li>
                    @endforeach
                </ul>
            @else
                <x-empty-state title="No students to display" message="Students on your roster appear here when they match your filters." art="robot" />
            @endif
            {{ $students->links() }}
        </section>

        <section class="surface dashboard-panel" aria-labelledby="rfid-register-history">
            <h2 id="rfid-register-history" class="panel-title">Registration history</h2>
            <p class="panel-caption">{{ $history->total() }} {{ str('card')->plural($history->total()) }} across matching students</p>
            @if ($history->isNotEmpty())
                <ul class="mt-3 divide-y divide-warm-line">
                    @foreach ($history as $card)
                        <li>
                            <a href="{{ route('teacher.rfid.show', $card) }}" class="flex flex-wrap items-center gap-2.5 rounded-lg py-3 hover:bg-cream">
                                <span class="icon-tile tone-blue"><x-icon name="card" /></span>
                                <div class="min-w-0 grow basis-36">
                                    <p class="text-sm font-bold wrap-anywhere">{{ $card->student->name }}</p>
                                    <p class="text-xs text-muted wrap-anywhere">{{ $card->displayName() }}</p>
                                    <code class="rfid-uid mt-0.5 text-xs">{{ $card->uid }}</code>
                                </div>
                                <x-rfid-status :status="$card->status" />
                                <x-icon name="chevron-right" class="ms-auto size-4 text-muted" />
                            </a>
                        </li>
                    @endforeach
                </ul>
            @else
                <x-empty-state title="No registrations to display" message="Card requests appear here with their current status." />
            @endif
            {{ $history->links() }}
        </section>
    </div>
</x-dashboard-layout>
