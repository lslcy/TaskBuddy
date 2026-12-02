<x-dashboard-layout title="Student details">
    <div class="mt-5">
        <a href="{{ route('teacher.students.index') }}" class="text-sm font-bold text-navy underline underline-offset-3">Back to Students</a>
    </div>

    <section class="mt-4 max-w-3xl rounded-3xl border border-warm-line bg-white p-5 sm:p-7" aria-labelledby="student-name">
        <div class="flex items-center gap-3">
            <span class="grid size-12 shrink-0 place-items-center rounded-2xl bg-orange-soft">
                <x-icon name="profile" />
            </span>
            <h2 id="student-name" class="min-w-0 text-xl font-extrabold wrap-anywhere sm:text-2xl">{{ $student->name }}</h2>
        </div>
        <dl class="mt-5 grid gap-4 rounded-2xl bg-cream px-5 py-4 sm:grid-cols-2">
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
                <dd class="mt-1 font-bold wrap-anywhere">{{ $pointsFromTeacher }}</dd>
            </div>
        </dl>

        <details class="mt-6 border-t border-warm-line pt-5">
            <summary class="w-fit cursor-pointer rounded-lg px-2 py-2 text-sm font-bold text-red-800 hover:bg-red-50
                focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-800">Remove from roster</summary>
            <div class="mt-3 rounded-2xl border border-red-100 bg-red-50 p-4">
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
