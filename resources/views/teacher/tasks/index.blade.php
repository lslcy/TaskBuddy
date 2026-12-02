<x-dashboard-layout title="Tasks">
    <section class="dashboard-hero mt-6 flex flex-wrap items-center justify-between gap-5 rounded-3xl border border-warm-line p-5 sm:px-7"
        aria-label="Task summary">
        <dl class="grid grid-cols-2 gap-5 sm:gap-9">
            <div>
                <dt class="text-sm font-semibold text-muted">Your tasks</dt>
                <dd class="mt-0.5 text-2xl leading-tight font-extrabold">{{ $total }}</dd>
            </div>
            <div>
                <dt class="text-sm font-semibold text-muted">Student assignments</dt>
                <dd class="mt-0.5 text-2xl leading-tight font-extrabold">{{ $assignmentCount }}</dd>
            </div>
        </dl>
        <a href="{{ route('teacher.tasks.create') }}" class="button-primary">Create Task</a>
    </section>

    <section class="mt-6 overflow-hidden rounded-3xl border border-warm-line bg-white" aria-label="Your tasks">
        <div class="border-b border-warm-line p-4 sm:p-5">
            <form action="{{ route('teacher.tasks.index') }}" method="GET" class="flex flex-wrap items-end gap-2">
                <div class="min-w-0 flex-1 basis-48">
                    <label for="task-search" class="sr-only">Search tasks</label>
                    <div class="field-shell">
                        <input id="task-search" name="search" type="search" value="{{ $search }}" maxlength="255" placeholder="Search by title or subject">
                    </div>
                </div>
                <div>
                    <label for="task-status" class="sr-only">Task status</label>
                    <select id="task-status" name="status" class="min-h-12 rounded-xl border border-warm-line bg-white px-3 text-sm font-bold
                        focus-visible:outline-2 focus-visible:outline-orange">
                        <option value="">All statuses</option>
                        @foreach (\App\TaskStatus::cases() as $option)
                            <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="button-secondary">Search</button>
                @if ($search !== '' || $status !== null)
                    <a class="button-secondary" href="{{ route('teacher.tasks.index') }}">Clear</a>
                @endif
            </form>
            <p class="mt-3 text-sm text-muted">Deadlines are shown in Asia/Manila.</p>
            @if ($search !== '' || $status !== null)
                <p role="status" class="mt-1 text-sm text-muted">{{ $tasks->total() }} {{ str('match')->plural($tasks->total()) }}</p>
            @endif
        </div>

        <x-task-list :tasks="$tasks" :teacher="true">
            <x-slot:empty>
                @if ($total === 0)
                    <h2 class="mt-4 text-lg font-extrabold">No tasks yet.</h2>
                    <p class="mt-1 text-sm text-muted">Create a draft to prepare your first assignment.</p>
                    <a href="{{ route('teacher.tasks.create') }}" class="button-primary mt-4">Create Task</a>
                @else
                    <h2 class="mt-4 text-lg font-extrabold">No tasks match these filters.</h2>
                    <p class="mt-1 text-sm text-muted">Try a different title, subject, or status.</p>
                @endif
            </x-slot:empty>
        </x-task-list>
    </section>
</x-dashboard-layout>
