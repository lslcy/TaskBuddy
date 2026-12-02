<x-dashboard-layout title="Task details">
    <div class="mt-5 flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('teacher.tasks.index') }}" class="text-sm font-bold text-navy underline underline-offset-3">Back to Tasks</a>
        @if ($task->status === \App\TaskStatus::Draft)
            <a href="{{ route('teacher.tasks.edit', $task) }}" class="button-secondary">Edit Draft</a>
        @endif
    </div>

    <x-task-details :task="$task" :status="$task->status->label()" />

    @if ($task->status === \App\TaskStatus::Draft)
        <section class="mt-5 rounded-3xl border border-warm-line bg-white p-5 sm:p-7" aria-labelledby="assignment-plan">
            <h2 id="assignment-plan" class="text-lg font-extrabold">Assignment plan</h2>
            <p class="mt-1 text-sm text-muted">{{ $task->draft_student_ids === null ? 'All students on your roster at publication.' : 'Selected students on your roster.' }}</p>
            <p class="mt-2 font-bold">{{ $plannedCount }} {{ str('current recipient')->plural($plannedCount) }}</p>
            @if ($task->draft_student_ids !== null && $plannedCount < count($task->draft_student_ids))
                <p class="mt-2 text-sm font-semibold text-red-800">Your roster changed. Edit this draft to update the selected students.</p>
            @endif

            @foreach (['student_ids', 'deadline_at'] as $field)
                @error($field)
                    <p role="alert" class="mt-2 text-sm font-medium text-red-700">{{ $message }}</p>
                @enderror
            @endforeach

            <div class="mt-5 space-y-3 border-t border-warm-line pt-5">
                <details>
                    <summary class="button-primary cursor-pointer">Publish Task</summary>
                    <div class="mt-3 rounded-2xl bg-cream p-4">
                        <p class="font-semibold">Publish this task and assign it to the students in the plan?</p>
                        <p class="mt-1 text-sm text-muted">Publication fixes the deadline, point range, and recipient list.</p>
                        <form method="POST" action="{{ route('teacher.tasks.publish', $task) }}" class="mt-3">
                            @csrf
                            <button type="submit" class="button-primary">Confirm publish</button>
                        </form>
                    </div>
                </details>
                <details>
                    <summary class="w-fit cursor-pointer rounded-lg px-2 py-2 text-sm font-bold text-red-800 hover:bg-red-50
                        focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-800">Delete Draft</summary>
                    <div class="mt-3 rounded-2xl bg-red-50 p-4">
                        <p class="font-semibold">Permanently delete this draft?</p>
                        <form method="POST" action="{{ route('teacher.tasks.destroy', $task) }}" class="mt-3">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="button-danger">Confirm deletion</button>
                        </form>
                    </div>
                </details>
            </div>
        </section>
    @else
        <section class="mt-5 rounded-3xl border border-warm-line bg-white p-5 sm:p-7" aria-labelledby="assigned-students">
            <h2 id="assigned-students" class="text-lg font-extrabold">Assigned students ({{ $assignments->total() }})</h2>
            @if ($assignments->isEmpty())
                <p class="mt-2 text-sm text-muted">No students on this page.</p>
            @else
                <ul class="mt-3 divide-y divide-warm-line">
                    @foreach ($assignments as $assignment)
                        <li class="flex flex-wrap justify-between gap-2 py-2.5 text-sm">
                            <span class="font-semibold wrap-anywhere">{{ $assignment->student->name }}</span>
                            @if ($assignment->student->studentProfile)
                                <span class="text-muted wrap-anywhere">{{ $assignment->student->studentProfile->student_number }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($assignments->hasPages())
                <div class="mt-3 border-t border-warm-line pt-3">{{ $assignments->links() }}</div>
            @endif
        </section>

        @if ($task->status === \App\TaskStatus::Published)
            <details class="mt-5 rounded-3xl border border-warm-line bg-white p-5 sm:p-7">
                <summary class="button-secondary cursor-pointer">Close Task</summary>
                <div class="mt-3 rounded-2xl bg-cream p-4">
                    <p class="font-semibold">Close this task?</p>
                    <p class="mt-1 text-sm text-muted">Assigned students will still be able to view the closed task.</p>
                    <form method="POST" action="{{ route('teacher.tasks.close', $task) }}" class="mt-3">
                        @csrf
                        <button type="submit" class="button-primary">Confirm close</button>
                    </form>
                </div>
            </details>
        @endif
    @endif
</x-dashboard-layout>
