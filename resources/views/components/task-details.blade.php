@props(['task', 'status', 'teacherName' => null])

<section aria-labelledby="task-title" class="surface dashboard-panel">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="flex min-w-0 items-start gap-3">
            <span class="icon-tile tone-orange"><x-icon name="book" /></span>
            <div class="min-w-0">
            <p class="text-sm font-semibold text-muted wrap-anywhere">{{ $task->subject }}</p>
            <h2 id="task-title" class="mt-1 text-2xl font-extrabold tracking-tight wrap-anywhere sm:text-3xl">{{ $task->title }}</h2>
            </div>
        </div>
        <x-task-status :status="$status" />
    </div>

    <dl @class(['mt-5 grid gap-4 rounded-2xl bg-cream p-4 sm:grid-cols-2', 'xl:grid-cols-3' => $teacherName !== null])>
        <div>
            <dt class="flex items-center gap-1.5 text-sm font-semibold text-muted"><x-icon name="calendar" class="size-4" /> Deadline</dt>
            <dd class="mt-1 font-bold">
                <time datetime="{{ $task->localDeadline()->toIso8601String() }}">{{ $task->localDeadline()->format('M j, Y \a\t g:i A') }}</time>
                <span class="block text-sm font-normal text-muted">Asia/Manila</span>
            </dd>
        </div>
        <div>
            <dt class="flex items-center gap-1.5 text-sm font-semibold text-muted"><x-icon name="star" class="size-4" /> Potential points</dt>
            <dd class="mt-1 font-bold">{{ $task->minimum_points }} to {{ $task->maximum_points }} points</dd>
        </div>
        @if ($teacherName !== null)
            <div>
                <dt class="flex items-center gap-1.5 text-sm font-semibold text-muted"><x-icon name="teacher" class="size-4" /> Teacher</dt>
                <dd class="mt-1 font-bold wrap-anywhere">{{ $teacherName }}</dd>
            </div>
        @endif
    </dl>

    <h3 class="mt-6 text-lg font-extrabold">Instructions</h3>
    <p class="mt-2 leading-relaxed wrap-anywhere whitespace-pre-wrap text-navy">{{ $task->description }}</p>
</section>
