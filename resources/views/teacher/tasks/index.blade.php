<x-dashboard-layout title="Tasks" description="Create assignments, manage drafts, and track published work.">
    <x-slot:actions><x-button :href="route('teacher.tasks.create')" icon="plus">Create Task</x-button></x-slot:actions>

    <section class="mb-5 grid max-w-2xl gap-3 sm:grid-cols-2" aria-label="Task summary">
        <x-stat-card label="Your tasks" :value="$total" icon="tasks" />
        <x-stat-card label="Student assignments" :value="$assignmentCount" icon="users" tone="blue" />
    </section>

    <section class="space-y-4" aria-labelledby="task-list-heading">
        <div class="surface dashboard-panel">
            <h2 id="task-list-heading" class="panel-title">Assignment library</h2>
            <p class="panel-caption">Deadlines are shown in Asia/Manila.</p>
            <form action="{{ route('teacher.tasks.index') }}" method="GET" class="mt-4 flex flex-wrap items-end gap-2">
                <div class="min-w-0 flex-1 basis-44">
                    <label for="task-search" class="sr-only">Search tasks</label>
                    <div class="field-shell">
                        <x-icon name="search" />
                        <input id="task-search" name="search" type="search" value="{{ $search }}" maxlength="255" placeholder="Search by title or subject">
                    </div>
                </div>
                <label for="task-status" class="sr-only">Task status</label>
                <select id="task-status" name="status" class="min-h-12 max-w-full rounded-xl border border-warm-line bg-white px-3 text-sm font-bold">
                    <option value="">All statuses</option>
                    @foreach (\App\TaskStatus::cases() as $option)
                        <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->label() }}</option>
                    @endforeach
                </select>
                <x-button type="submit" kind="secondary">Search</x-button>
                @if ($search !== '' || $status !== null)
                    <x-button :href="route('teacher.tasks.index')" kind="secondary">Clear</x-button>
                @endif
            </form>
            @if ($search !== '' || $status !== null)
                <p role="status" class="mt-3 text-sm text-muted">{{ $tasks->total() }} {{ str('match')->plural($tasks->total()) }}</p>
            @endif
        </div>

        @if ($total === 0)
            <x-empty-state class="surface" title="No tasks yet."
                message="Create a draft to prepare your first assignment.">
                <x-button :href="route('teacher.tasks.create')" icon="plus">Create Task</x-button>
            </x-empty-state>
        @elseif ($tasks->total() === 0)
            <x-empty-state class="surface" title="No tasks match these filters."
                message="Try a different title, subject, or status." />
        @else
            <x-task-list :tasks="$tasks" :teacher="true" />
        @endif
    </section>
</x-dashboard-layout>
