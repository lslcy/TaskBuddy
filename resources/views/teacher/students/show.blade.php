<x-dashboard-layout title="Student details">
    <section class="surface dashboard-panel max-w-4xl" aria-labelledby="student-name">
        <div class="flex items-center gap-3">
            <x-avatar :name="$student->name" class="size-14 text-lg" />
            <h2 id="student-name" class="min-w-0 text-xl font-extrabold wrap-anywhere sm:text-2xl">{{ $student->name }}</h2>
        </div>
        <dl class="mt-5 grid gap-4 rounded-2xl bg-cream px-5 py-4 md:grid-cols-3">
            <div class="min-w-0">
                <dt class="text-sm font-semibold text-muted">Student number</dt>
                <dd class="mt-1 font-bold wrap-anywhere">{{ $student->studentProfile?->student_number ?? 'Unavailable' }}</dd>
            </div>
            <div class="min-w-0">
                <dt class="text-sm font-semibold text-muted">Email address</dt>
                <dd class="mt-1 font-bold wrap-anywhere">{{ $student->email }}</dd>
            </div>
            <div class="min-w-0">
                <dt class="text-sm font-semibold text-muted">Points earned from your tasks</dt>
                <dd class="mt-1 flex items-center gap-2 font-bold wrap-anywhere"><x-icon name="star" class="size-4 text-orange-deep" /> {{ $pointsFromTeacher }}</dd>
            </div>
        </dl>

        <div class="mt-4 flex flex-wrap items-center gap-3 rounded-xl border border-warm-line p-3.5">
            <span class="icon-tile tone-blue"><x-icon name="card" /></span>
            <div class="min-w-0 flex-1 basis-36">
                <h3 class="text-sm font-extrabold">RFID registration</h3>
                <div class="mt-1.5 flex flex-wrap gap-1.5">
                    <x-rfid-status :status="$student->activeRfidCard?->status" />
                    @if ($student->pending_cards_count)
                        <span class="rfid-status tone-orange">{{ $student->pending_cards_count }} pending</span>
                    @endif
                </div>
            </div>
            <x-button :href="route('teacher.rfid.create', ['student' => $student->id])" kind="secondary">
                {{ $student->activeRfidCard ? 'Request replacement' : 'Register card' }}
            </x-button>
        </div>

        <details class="mt-6 border-t border-warm-line pt-5">
            <summary class="button-secondary cursor-pointer text-red-800">Remove from roster</summary>
            <div class="mt-3 rounded-2xl border border-red-200 bg-red-50 p-4">
                <p class="font-bold wrap-anywhere">Remove {{ $student->name }} from your roster?</p>
                <p class="mt-1 text-sm text-muted">The student can still sign in and stay on any other teachers’ rosters.</p>
                <form method="POST" action="{{ route('teacher.students.destroy', $student) }}" class="mt-4">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="button-danger">Confirm removal</button>
                </form>
            </div>
        </details>
    </section>
</x-dashboard-layout>
