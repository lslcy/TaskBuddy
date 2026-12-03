@props(['tasks', 'teacher' => false, 'assignments' => []])

@if ($tasks->isEmpty())
    <x-empty-state class="surface" title="No tasks on this page.">
        <x-button :href="$tasks->url(1)" kind="secondary">Back to first page</x-button>
    </x-empty-state>
@else
    <ul class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($tasks as $task)
            <li class="min-w-0">
                <x-task-card :task="$task" :teacher="$teacher" :assignment="$assignments[$task->id] ?? null" />
            </li>
        @endforeach
    </ul>
@endif

@if ($tasks->hasPages())
    <div class="surface p-4 sm:p-5">{{ $tasks->links() }}</div>
@endif
