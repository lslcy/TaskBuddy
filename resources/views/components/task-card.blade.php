@props(['task', 'teacher' => false, 'assignment' => null])

@php
    $subject = str($task->subject)->lower();
    [$icon, $tone] = match (true) {
        $subject->contains(['math', 'algebra', 'geometry']) => ['math', 'purple'],
        $subject->contains(['science', 'biology', 'chemistry', 'physics']) => ['science', 'blue'],
        $subject->contains(['language', 'english', 'writing', 'filipino']) => ['write', 'green'],
        default => ['book', 'orange'],
    };
    $deadline = $task->localDeadline();
@endphp

<a href="{{ route($teacher ? 'teacher.tasks.show' : 'student.tasks.show', $task) }}" class="task-card">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <span class="icon-tile tone-{{ $tone }}"><x-icon :name="$icon" /></span>
        <x-task-status :status="$teacher ? $task->status->label() : $task->studentStatus()" />
    </div>
    <div class="min-w-0">
        <p class="text-xs font-semibold text-muted wrap-anywhere">{{ $task->subject }}</p>
        <h3 class="mt-1 text-base font-extrabold wrap-anywhere">{{ $task->title }}</h3>
    </div>
    <div class="mt-auto grid gap-2 border-t border-warm-line pt-3 text-sm">
        <p class="flex items-start gap-2 text-muted">
            <x-icon name="calendar" class="mt-0.5 size-4 shrink-0" />
            <time datetime="{{ $deadline->toIso8601String() }}">Due {{ $deadline->format('M j, Y g:i A') }}</time>
        </p>
        <p class="flex items-start gap-2 font-semibold">
            <x-icon name="star" class="mt-0.5 size-4 shrink-0 text-orange-deep" />
            <span>{{ $task->minimum_points }} to {{ $task->maximum_points }} points</span>
        </p>
        <div class="flex flex-wrap items-center justify-between gap-1 text-xs">
            @if ($teacher)
                <span class="text-muted">{{ $task->assignments_count }} assigned</span>
            @else
                <span class="text-muted wrap-anywhere">{{ $task->teacher->name }}</span>
                <span class="font-semibold">{{ $assignment?->latestSubmission?->status->label() ?? 'No submission' }}</span>
            @endif
            <x-icon name="chevron-right" class="ms-auto size-4 shrink-0 text-muted" />
        </div>
    </div>
</a>

