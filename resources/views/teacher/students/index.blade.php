<x-dashboard-layout title="Students">
    <section class="dashboard-hero mt-6 flex flex-wrap items-center justify-between gap-4 rounded-3xl border border-warm-line p-5 sm:px-7"
        aria-label="Roster summary">
        <div class="flex items-center gap-3">
            <span class="grid size-12 shrink-0 place-items-center rounded-2xl bg-orange-soft text-navy">
                <x-icon name="users" />
            </span>
            <div>
                <p class="text-sm font-semibold text-muted">Students in your roster</p>
                <p class="text-2xl leading-tight font-extrabold">{{ $total }}</p>
            </div>
        </div>
        <a href="{{ route('teacher.students.create') }}" class="button-primary">Add Student</a>
    </section>

    <section class="mt-6 rounded-3xl border border-warm-line bg-white" aria-label="Student roster">
        <div class="border-b border-warm-line p-4 sm:p-5">
            <form action="{{ route('teacher.students.index') }}" method="GET" class="flex flex-wrap items-end gap-2">
                <div class="min-w-0 flex-1 basis-44">
                    <label for="student-search" class="sr-only">Search students</label>
                    <div class="field-shell">
                        <input id="student-search" name="search" type="search" value="{{ $search }}" maxlength="255"
                            placeholder="Name, email, or student number">
                    </div>
                </div>
                <button type="submit" class="button-secondary">Search</button>
                @if ($search !== '')
                    <a href="{{ route('teacher.students.index') }}" class="button-secondary">Clear</a>
                @endif
            </form>
            @if ($search !== '')
                <p role="status" class="mt-3 text-sm text-muted">{{ $students->total() }} {{ str('match')->plural($students->total()) }}</p>
            @endif
        </div>

        @if ($students->isEmpty())
            <div class="px-5 py-12 text-center">
                <span class="mx-auto grid size-12 place-items-center rounded-2xl bg-orange-soft">
                    <x-icon name="users" />
                </span>
                @if ($total === 0)
                    <h2 class="mt-4 text-lg font-extrabold">No students on your roster yet.</h2>
                    <p class="mt-1 text-sm text-muted">Add a student to set up their TaskBuddy account.</p>
                    <a href="{{ route('teacher.students.create') }}" class="button-primary mt-4">Add Student</a>
                @elseif ($students->total() === 0)
                    <h2 class="mt-4 text-lg font-extrabold">No students match your search.</h2>
                    <p class="mt-1 text-sm text-muted">Try a different name, email, or student number.</p>
                @else
                    <h2 class="mt-4 text-lg font-extrabold">No students on this page.</h2>
                    <a href="{{ $students->url(1) }}" class="button-secondary mt-4">Back to first page</a>
                @endif
            </div>
        @else
            <div aria-hidden="true"
                class="hidden grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)_minmax(0,0.65fr)_auto] gap-4 border-b border-warm-line bg-cream/60 px-5 py-3 text-sm font-bold md:grid">
                <span>Name</span>
                <span>Email</span>
                <span>Student number</span>
                <span class="invisible">View</span>
            </div>
            <ul class="divide-y divide-warm-line">
                @foreach ($students as $student)
                    <li>
                        <a href="{{ route('teacher.students.show', $student) }}"
                            class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-1 px-5 py-4 hover:bg-cream
                                focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-navy
                                md:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)_minmax(0,0.65fr)_auto]">
                            <span class="font-bold wrap-anywhere">{{ $student->name }}</span>
                            <span class="col-start-1 text-sm text-muted wrap-anywhere md:col-start-auto">{{ $student->email }}</span>
                            <span class="col-start-1 text-sm text-muted wrap-anywhere md:col-start-auto">
                                @if ($student->studentProfile)
                                    <span class="md:sr-only">Student number </span>{{ $student->studentProfile->student_number }}
                                @else
                                    Student number unavailable
                                @endif
                            </span>
                            <span class="col-start-2 row-start-1 row-span-3 text-sm font-bold text-navy underline underline-offset-3
                                md:col-start-auto md:row-start-auto md:row-span-1" aria-hidden="true">View</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($students->hasPages())
            <div class="border-t border-warm-line p-4 sm:p-5">
                {{ $students->links() }}
            </div>
        @endif
    </section>
</x-dashboard-layout>
