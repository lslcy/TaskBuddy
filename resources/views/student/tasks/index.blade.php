<x-dashboard-layout title="My Tasks">
    <section class="dashboard-hero mt-6 rounded-3xl border border-warm-line p-5 sm:px-7" aria-label="Assigned task summary">
        <p class="text-sm font-semibold text-muted">Assigned tasks</p>
        <p class="mt-0.5 text-2xl leading-tight font-extrabold">{{ $total }}</p>
        <p class="mt-2 text-sm text-muted">Deadlines use Asia/Manila time.</p>
    </section>

    <section class="mt-6 overflow-hidden rounded-3xl border border-warm-line bg-white" aria-label="My assigned tasks">
        <div class="border-b border-warm-line p-4 sm:p-5">
            <form action="{{ route('student.tasks.index') }}" method="GET" class="flex flex-wrap items-end gap-2">
                <div class="min-w-0 flex-1 basis-44">
                    <label for="task-search" class="sr-only">Search your tasks</label>
                    <div class="field-shell">
                        <input id="task-search" name="search" type="search" value="{{ $search }}" maxlength="255" placeholder="Search by title or subject">
                    </div>
                </div>
                <button type="submit" class="button-secondary">Search</button>
                @if ($search !== '')
                    <a href="{{ route('student.tasks.index') }}" class="button-secondary">Clear</a>
                @endif
            </form>
            @if ($search !== '')
                <p role="status" class="mt-3 text-sm text-muted">{{ $tasks->total() }} {{ str('match')->plural($tasks->total()) }}</p>
            @endif
        </div>

        <x-task-list :tasks="$tasks" :assignments="$assignments">
            <x-slot:empty>
                @if ($total === 0)
                    <h2 class="mt-4 text-lg font-extrabold">No assigned tasks yet.</h2>
                    <p class="mt-1 text-sm text-muted">Tasks will appear here after a teacher publishes them for you.</p>
                @else
                    <h2 class="mt-4 text-lg font-extrabold">No tasks match your search.</h2>
                    <p class="mt-1 text-sm text-muted">Try a different title or subject.</p>
                @endif
            </x-slot:empty>
        </x-task-list>
    </section>
</x-dashboard-layout>
