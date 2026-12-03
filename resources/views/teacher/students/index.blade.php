<x-dashboard-layout title="Students" description="Manage your class roster and view student profiles.">
    <x-slot:actions>
        <x-button :href="route('teacher.students.create')" icon="plus">Add Student</x-button>
    </x-slot:actions>

    <div class="mb-5 grid max-w-sm gap-3">
        <x-stat-card label="Students in your roster" :value="$total" icon="users" />
    </div>

    <section class="surface overflow-hidden" aria-labelledby="roster-heading">
        <div class="dashboard-panel">
            <h2 id="roster-heading" class="panel-title">Class roster</h2>
            <form action="{{ route('teacher.students.index') }}" method="GET" class="mt-4 flex flex-wrap items-end gap-2">
                <div class="min-w-0 flex-1 basis-44">
                    <label for="student-search" class="sr-only">Search students</label>
                    <div class="field-shell">
                        <x-icon name="search" />
                        <input id="student-search" name="search" type="search" value="{{ $search }}" maxlength="255"
                            placeholder="Name, email, or student number">
                    </div>
                </div>
                <x-button type="submit" kind="secondary">Search</x-button>
                @if ($search !== '')
                    <x-button :href="route('teacher.students.index')" kind="secondary">Clear</x-button>
                @endif
            </form>
            @if ($search !== '')
                <p role="status" class="mt-3 text-sm text-muted">{{ $students->total() }} {{ str('match')->plural($students->total()) }}</p>
            @endif
        </div>

        @if ($students->isNotEmpty())
            <x-data-table caption="Students in your roster">
                <thead>
                    <tr>
                        <th scope="col">Student</th>
                        <th scope="col" class="table-desktop">Email</th>
                        <th scope="col" class="table-desktop">Student number</th>
                        <th scope="col"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($students as $student)
                        <tr>
                            <td>
                                <div class="flex items-start gap-2.5">
                                    <x-avatar :name="$student->name" />
                                    <div class="min-w-0 self-center">
                                        <p class="font-bold wrap-anywhere">{{ $student->name }}</p>
                                        <p class="mt-0.5 text-xs text-muted wrap-anywhere sm:hidden">{{ $student->email }}</p>
                                        <p class="mt-0.5 text-xs text-muted wrap-anywhere sm:hidden">
                                            {{ $student->studentProfile?->student_number ?? 'Student number unavailable' }}
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td class="table-desktop text-muted wrap-anywhere">{{ $student->email }}</td>
                            <td class="table-desktop text-muted wrap-anywhere">{{ $student->studentProfile?->student_number ?? 'Student number unavailable' }}</td>
                            <td class="w-1">
                                <x-button :href="route('teacher.students.show', $student)" kind="secondary"
                                    :aria-label="'View '.$student->name">View</x-button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-data-table>
        @elseif ($total === 0)
            <x-empty-state title="No students on your roster yet." message="Add a student to set up their TaskBuddy account.">
                <x-button :href="route('teacher.students.create')" icon="plus">Add Student</x-button>
            </x-empty-state>
        @elseif ($students->total() === 0)
            <x-empty-state title="No students match your search." message="Try a different name, email, or student number." />
        @else
            <x-empty-state title="No students on this page.">
                <x-button :href="$students->url(1)" kind="secondary">Back to first page</x-button>
            </x-empty-state>
        @endif

        @if ($students->hasPages())
            <div class="border-t border-warm-line p-4 sm:p-5">{{ $students->links() }}</div>
        @endif
    </section>
</x-dashboard-layout>
