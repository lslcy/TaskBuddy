<x-dashboard-layout title="RFID card details">
    @php($registered = $card->registered_at->setTimezone(\App\Models\Task::ACADEMIC_TIMEZONE))
    <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)]">
        <section class="surface dashboard-panel">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <span class="icon-tile tone-blue"><x-icon name="card" /></span>
                    <h2 class="panel-title mt-3 wrap-anywhere">{{ $card->displayName() }}</h2>
                    <code class="rfid-uid mt-1">{{ $card->uid }}</code>
                </div>
                <x-rfid-status :status="$card->status" />
            </div>
            <dl class="mt-4 grid gap-3 rounded-xl bg-cream p-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="font-semibold text-muted">Student</dt>
                    <dd class="mt-1 wrap-anywhere">
                        <a class="font-bold underline underline-offset-3" href="{{ route('teacher.students.show', $card->student) }}">{{ $card->student->name }}</a>
                    </dd>
                </div>
                <div>
                    <dt class="font-semibold text-muted">Student number</dt>
                    <dd class="mt-1 font-bold wrap-anywhere">{{ $card->student->studentProfile?->student_number ?? 'Unavailable' }}</dd>
                </div>
                <div>
                    <dt class="font-semibold text-muted">Requested by</dt>
                    <dd class="mt-1 font-bold wrap-anywhere">{{ $card->registrar->name }}</dd>
                </div>
                <div>
                    <dt class="font-semibold text-muted">Requested in Manila time</dt>
                    <dd class="mt-1 font-bold"><time datetime="{{ $registered->toIso8601String() }}">{{ $registered->format('M j, Y g:i A') }}</time></dd>
                </div>
            </dl>

            @error('card')<p role="alert" class="mt-3 rounded-lg bg-red-50 p-3 text-sm font-semibold text-red-800">{{ $message }}</p>@enderror
            @if ($card->status === \App\RfidCardStatus::Pending)
                <p class="panel-caption mt-4">The student must confirm this request to activate the card.</p>
                @if ($card->registered_by === auth()->id())
                    <div class="mt-3">
                        <x-rfid-confirmation :id="'cancel-card-'.$card->id" :action="route('teacher.rfid.destroy', $card)"
                            label="Cancel request" title="Cancel this request?" message="The student will no longer be able to confirm it."
                            confirm-label="Cancel registration" kind="danger" method="DELETE" />
                    </div>
                @endif
            @elseif ($card->status === \App\RfidCardStatus::Active)
                <x-button :href="route('teacher.rfid.create', ['student' => $card->student_id])" kind="secondary" class="mt-4">Request replacement</x-button>
            @endif
        </section>

        <section class="surface dashboard-panel">
            <h2 class="panel-title">Card history</h2>
            <p class="panel-caption">Times shown in Asia/Manila.</p>
            <x-rfid-history :events="$card->events" />
        </section>
    </div>
</x-dashboard-layout>
