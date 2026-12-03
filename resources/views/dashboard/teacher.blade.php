<x-dashboard-layout title="Teacher dashboard" description="Your classroom at a glance.">
    <x-slot:actions>
        <x-button :href="route('teacher.students.create')" kind="secondary" icon="users">Add Student</x-button>
    </x-slot:actions>

    <x-welcome-banner :teacher="true">
        <div class="mt-4 flex flex-wrap gap-2">
            <x-button :href="route('teacher.tasks.create')" icon="plus">Create Task</x-button>
            <x-button :href="route('teacher.approvals.index', ['status' => 'pending'])" kind="secondary" icon="approval">Review Work</x-button>
        </div>
    </x-welcome-banner>

    <section class="mt-5 grid grid-cols-2 gap-3 xl:grid-cols-4" aria-label="Classroom statistics">
        <x-stat-card label="Students on roster" :value="$studentCount" icon="users" tone="blue" :href="route('teacher.students.index')" />
        <x-stat-card label="Your tasks" :value="$taskCount" icon="tasks" tone="purple" :href="route('teacher.tasks.index')" />
        <x-stat-card label="Pending review" :value="$counts['pending']" icon="approval" :href="route('teacher.approvals.index', ['status' => 'pending'])" />
        <x-stat-card label="Points awarded" :value="$awardedPoints" icon="star" tone="gold" />
    </section>

    <div class="mt-5 grid gap-4 xl:grid-cols-[1.24fr_1fr]">
        <x-activity-chart title="Submission activity" description="Submissions received over the last seven days, in Manila time."
            :series="$activity" unit="submissions" empty="No submissions in the last seven days." />

        <section class="surface dashboard-panel">
            <h2 class="panel-title">Task status</h2>
            @if ($taskCount)
                <ul class="mt-4 space-y-3.5">
                    @foreach (\App\TaskStatus::cases() as $status)
                        @php($total = $taskStatuses[$status->value] ?? 0)
                        <li>
                            <a href="{{ route('teacher.tasks.index', ['status' => $status->value]) }}" class="flex items-center justify-between gap-2 rounded-md text-sm font-semibold hover:underline">
                                <x-task-status :status="$status->label()" />
                                <span>{{ $total }}</span>
                            </a>
                            <progress class="progress-track mt-1.5" max="{{ $taskCount }}" value="{{ $total }}" aria-label="{{ $status->label() }} tasks"></progress>
                        </li>
                    @endforeach
                </ul>
            @else
                <x-empty-state title="No tasks yet" message="Create a task to see its status here." class="chart-empty" />
            @endif
        </section>
    </div>

    <div class="mt-4 grid gap-4 xl:grid-cols-[1.24fr_1fr]">
        <section class="surface dashboard-panel">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="panel-title">Recent submissions</h2>
                <a href="{{ route('teacher.approvals.index') }}" class="text-sm font-bold text-[#963d0c] hover:underline">All submissions</a>
            </div>
            <div class="mt-3 flex flex-wrap gap-2 text-xs font-semibold">
                <a href="{{ route('teacher.approvals.index', ['status' => 'approved']) }}" class="rounded-full bg-green-100 px-2.5 py-1 text-green-900 hover:underline">{{ $counts['approved'] }} approved</a>
                <a href="{{ route('teacher.approvals.index', ['status' => 'revision_required']) }}" class="rounded-full bg-orange-soft px-2.5 py-1 text-orange-950 hover:underline">{{ $counts['revision_required'] }} awaiting revision</a>
            </div>
            @if ($recent->isEmpty())
                <x-empty-state title="No submissions yet" message="Student work will appear here when it’s submitted." />
            @else
                <ul class="mt-3 divide-y divide-warm-line">
                    @foreach ($recent as $submission)
                        @php($submitted = $submission->submitted_at->setTimezone(\App\Models\Task::ACADEMIC_TIMEZONE))
                        <li>
                            <a href="{{ route('teacher.approvals.show', $submission) }}" class="flex flex-wrap items-center gap-3 rounded-lg py-3 hover:bg-cream/80">
                                <span aria-hidden="true" class="icon-tile tone-blue font-bold">{{ str($submission->assignment->student->name)->substr(0, 1)->upper() }}</span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-extrabold wrap-anywhere">{{ $submission->assignment->student->name }}</p>
                                    <p class="mt-0.5 text-sm text-muted wrap-anywhere">{{ $submission->assignment->task->title }}</p>
                                    <time datetime="{{ $submitted->toIso8601String() }}" class="mt-0.5 block text-xs text-muted">{{ $submitted->format('M j, g:i A') }}</time>
                                </div>
                                <x-task-status :status="$submission->status->label()" />
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
        <section class="surface dashboard-panel">
            <h2 class="panel-title">Upcoming deadlines</h2>
            @if ($upcoming->isEmpty())
                <x-empty-state title="No upcoming deadlines" message="Published tasks with future deadlines appear here." />
            @else
                <ul class="mt-3 divide-y divide-warm-line">
                    @foreach ($upcoming as $task)
                        <li>
                            <a href="{{ route('teacher.tasks.show', $task) }}" class="flex items-center gap-3 rounded-lg py-3 hover:bg-cream/80">
                                <span class="icon-tile tone-orange"><x-icon name="calendar" /></span>
                                <div class="min-w-0 grow">
                                    <p class="text-sm font-extrabold wrap-anywhere">{{ $task->title }}</p>
                                    <time datetime="{{ $task->localDeadline()->toIso8601String() }}" class="mt-1 block text-sm text-muted">{{ $task->localDeadline()->format('M j, g:i A') }}</time>
                                </div>
                                <x-icon name="chevron-right" class="size-4 text-muted" />
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <x-future-features :teacher="true" />
</x-dashboard-layout>
