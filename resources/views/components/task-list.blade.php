@props(['tasks', 'teacher' => false, 'assignments' => []])

@if ($tasks->isEmpty())
    <div class="px-5 py-12 text-center">
        <span class="mx-auto grid size-12 place-items-center rounded-2xl bg-orange-soft">
            <x-icon name="tasks" />
        </span>
        @if ($tasks->total() > 0)
            <h2 class="mt-4 text-lg font-extrabold">No tasks on this page.</h2>
            <a href="{{ $tasks->url(1) }}" class="button-secondary mt-4">Back to first page</a>
        @else
            {{ $empty }}
        @endif
    </div>
@else
    <ul class="divide-y divide-warm-line">
        @foreach ($tasks as $task)
            <li>
                <a href="{{ route($teacher ? 'teacher.tasks.show' : 'student.tasks.show', $task) }}"
                    class="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-x-3 gap-y-2 px-5 py-4 hover:bg-cream
                        focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-navy
                        md:grid-cols-[minmax(0,1fr)_auto_minmax(0,0.8fr)] md:items-center md:gap-x-6">
                    <div class="min-w-0">
                        <p class="font-bold wrap-anywhere">{{ $task->title }}</p>
                        <p class="mt-0.5 text-sm text-muted wrap-anywhere">{{ $task->subject }}</p>
                    </div>
                    <x-task-status :status="$teacher ? $task->status->label() : $task->studentStatus()" />
                    <div class="col-span-2 text-sm text-muted md:col-span-1 md:text-right">
                        <p>
                            <span class="font-semibold">Due</span>
                            <time datetime="{{ $task->localDeadline()->toIso8601String() }}">
                                {{ $task->localDeadline()->format('M j, Y g:i A') }}
                            </time>
                        </p>
                        @if ($teacher)
                            <p>{{ $task->assignments_count }} assigned</p>
                        @else
                            <p class="wrap-anywhere">{{ $task->teacher->name }}</p>
                            <p class="mt-1 font-semibold">{{ ($assignments[$task->id] ?? null)?->latestSubmission?->status->label() ?? 'No submission' }}</p>
                        @endif
                    </div>
                </a>
            </li>
        @endforeach
    </ul>
@endif

@if ($tasks->hasPages())
    <div class="border-t border-warm-line p-4 sm:p-5">{{ $tasks->links() }}</div>
@endif
