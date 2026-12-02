@props(['task', 'status', 'teacherName' => null])

<section aria-labelledby="task-title" class="mt-4 rounded-3xl border border-warm-line bg-white p-5 sm:p-7">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="text-sm font-semibold text-muted wrap-anywhere">{{ $task->subject }}</p>
            <h2 id="task-title" class="mt-1 text-2xl font-extrabold tracking-tight wrap-anywhere sm:text-3xl">{{ $task->title }}</h2>
        </div>
        <x-task-status :status="$status" />
    </div>

    <dl class="mt-5 grid gap-4 rounded-2xl bg-cream p-4 sm:grid-cols-2">
        <div>
            <dt class="text-sm font-semibold text-muted">Deadline</dt>
            <dd class="mt-1 font-bold">
                <time datetime="{{ $task->localDeadline()->toIso8601String() }}">{{ $task->localDeadline()->format('M j, Y \a\t g:i A') }}</time>
                <span class="block text-sm font-normal text-muted">Asia/Manila</span>
            </dd>
        </div>
        <div>
            <dt class="text-sm font-semibold text-muted">Potential points</dt>
            <dd class="mt-1 font-bold">{{ $task->minimum_points }} to {{ $task->maximum_points }} points</dd>
        </div>
        @if ($teacherName !== null)
            <div>
                <dt class="text-sm font-semibold text-muted">Teacher</dt>
                <dd class="mt-1 font-bold wrap-anywhere">{{ $teacherName }}</dd>
            </div>
        @endif
    </dl>

    <h3 class="mt-6 text-lg font-extrabold">Instructions</h3>
    <p class="mt-2 leading-relaxed wrap-anywhere whitespace-pre-wrap text-navy">{{ $task->description }}</p>
</section>
