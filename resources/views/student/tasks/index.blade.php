<x-dashboard-layout title="My Tasks" description="Find assignments, check deadlines, and submit your work.">

    <section class="mb-5 grid max-w-2xl gap-3 sm:grid-cols-2" aria-label="Task summary">
        <x-stat-card label="Assigned tasks" :value="$total" icon="tasks" />
    </section>

    <section class="space-y-4" aria-labelledby="task-list-heading">
        <div class="surface dashboard-panel">
            <h2 id="task-list-heading" class="panel-title">Your assignments</h2>
            <p class="panel-caption">Deadlines are shown in Asia/Manila.</p>
            <form action="{{ route('student.tasks.index') }}" method="GET" class="mt-4 flex flex-wrap items-end gap-2">
                <div class="min-w-0 flex-1 basis-44">
                    <label for="task-search" class="sr-only">Search tasks</label>
                    <div class="field-shell">
                        <x-icon name="search" />
                        <input id="task-search" name="search" type="search" value="{{ $search }}" maxlength="255" placeholder="Search by title or subject">
                    </div>
                </div>
                <label for="submission-status" class="sr-only">Submission status</label>
                <select id="submission-status" name="status" class="min-h-12 max-w-full rounded-xl border border-warm-line bg-white px-3 text-sm font-bold">
                    <option value="">All submission statuses</option>
                    @foreach (\App\SubmissionStatus::cases() as $option)
                        <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->label() }}</option>
                    @endforeach
                </select>
                <x-button type="submit" kind="secondary">Search</x-button>
                @if ($search !== '' || $status !== null)
                    <x-button :href="route('student.tasks.index')" kind="secondary">Clear</x-button>
                @endif
            </form>
            @if ($search !== '' || $status !== null)
                <p role="status" class="mt-3 text-sm text-muted">{{ $tasks->total() }} {{ str('match')->plural($tasks->total()) }}</p>
            @endif
        </div>

        @if ($total === 0)
            <x-empty-state class="surface" title="No assigned tasks yet."
                message="Tasks will appear here after a teacher publishes them for you." />
        @elseif ($tasks->total() === 0)
            <x-empty-state class="surface" :title="$status ? 'No tasks match these filters.' : 'No tasks match your search.'"
                message="Try a different title, subject, or submission status." />
        @else
            <x-task-list :tasks="$tasks" :assignments="$assignments" />
        @endif
    </section>
</x-dashboard-layout>
