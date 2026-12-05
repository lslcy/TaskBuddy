<x-dashboard-layout title="Student dashboard">
    <div class="grid gap-4 xl:grid-cols-[minmax(0,1.65fr)_minmax(0,1fr)]">
        <x-welcome-banner>
            <x-button :href="route('student.tasks.index')" icon="tasks" class="mt-4">View My Tasks</x-button>
        </x-welcome-banner>
        <x-wallet-card :balance="$pointBalance" :posted="$wallet?->balance ?? 0" :reserved="$wallet?->reserved_points ?? 0" :href="route('student.points.index')" />
    </div>

    <section class="mt-5 grid grid-cols-2 gap-3 xl:grid-cols-4" aria-label="Assignment statistics">
        <x-stat-card label="Active tasks" :value="$activeCount" icon="tasks" tone="blue" />
        <x-stat-card label="Pending review" :value="$counts['pending']" icon="history" :href="route('student.tasks.index', ['status' => 'pending'])" />
        <x-stat-card label="Approved tasks" :value="$counts['approved']" icon="approval" tone="green" :href="route('student.tasks.index', ['status' => 'approved'])" />
        <x-stat-card label="Revision required" :value="$counts['revision_required']" icon="write" tone="purple" :href="route('student.tasks.index', ['status' => 'revision_required'])" />
    </section>

    <div class="mt-5 grid gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.25fr)]">
        <section class="surface dashboard-panel">
            <h2 class="panel-title">Task completion</h2>
            @if ($taskCount > 0)
                @php($completed = (int) round($counts['approved'] * 100 / $taskCount))
                <div class="mt-4 flex items-end justify-between gap-2">
                    <p class="font-heading text-3xl font-extrabold">{{ $completed }}%</p>
                    <p class="text-sm font-semibold text-muted">{{ $counts['approved'] }} of {{ $taskCount }} approved</p>
                </div>
                <progress class="progress-track mt-3" max="{{ $taskCount }}" value="{{ $counts['approved'] }}" aria-label="Approved assignments"></progress>
                <a href="{{ route('student.tasks.index') }}" class="mt-4 inline-block text-sm font-bold text-[#963d0c] hover:underline">See assignments</a>
            @else
                <x-empty-state title="No assignments yet" message="Your progress appears after you receive your first task." art="robot" />
            @endif
        </section>
        <section class="surface dashboard-panel">
            <h2 class="panel-title">Upcoming deadlines</h2>
            @if ($upcoming->isEmpty())
                <x-empty-state title="No upcoming deadlines" message="Check My Tasks for your assigned work." />
            @else
                <ul class="mt-3 divide-y divide-warm-line">
                    @foreach ($upcoming as $task)
                        <li>
                            <a href="{{ route('student.tasks.show', $task) }}" class="flex items-center gap-3 rounded-lg py-3 hover:bg-cream/80">
                                <span class="icon-tile tone-purple"><x-icon name="calendar" /></span>
                                <div class="min-w-0 grow">
                                    <p class="text-sm font-extrabold wrap-anywhere">{{ $task->title }}</p>
                                    <p class="mt-0.5 text-sm text-muted wrap-anywhere">{{ $task->subject }} · {{ $task->teacher->name }}</p>
                                </div>
                                <time datetime="{{ $task->localDeadline()->toIso8601String() }}" class="text-right text-xs font-semibold text-muted">{{ $task->localDeadline()->format('M j, g:i A') }}</time>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <section class="surface dashboard-panel mt-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="panel-title">Recent points earned</h2>
            <a href="{{ route('student.points.index') }}" class="text-sm font-bold text-[#963d0c] hover:underline">Point history</a>
        </div>
        @if ($recentPoints->isEmpty())
            <x-empty-state title="No points earned yet" message="Your awards will appear here after your teacher approves your work." art="robot" />
        @else
            <ul class="mt-2 divide-y divide-warm-line">
                @foreach ($recentPoints as $transaction)
                    <li class="flex items-center gap-3 py-3">
                        <span class="icon-tile tone-gold"><x-icon name="star" /></span>
                        <div class="min-w-0 grow">
                            <p class="text-sm font-extrabold wrap-anywhere">{{ $transaction->assignment?->task?->title ?? $transaction->description }}</p>
                            <p class="mt-0.5 text-xs text-muted">{{ $transaction->created_at->setTimezone(\App\Models\Task::ACADEMIC_TIMEZONE)->format('M j, g:i A') }}</p>
                        </div>
                        <span class="shrink-0 rounded-full bg-orange-soft px-3 py-1 text-sm font-extrabold">+{{ $transaction->amount }} points</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="surface dashboard-panel mt-4 flex flex-wrap items-center gap-3" aria-labelledby="dashboard-card-status">
        <span class="icon-tile tone-blue"><x-icon name="card" /></span>
        <div class="min-w-0 flex-1 basis-44">
            <h2 id="dashboard-card-status" class="panel-title">My RFID Card</h2>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <x-rfid-status :status="$hasActiveCard ? \App\RfidCardStatus::Active : null" />
                @if ($pendingCards)
                    <span class="rfid-status tone-orange">{{ $pendingCards }} pending</span>
                @endif
            </div>
        </div>
        <x-button :href="route('student.rfid.index')" kind="secondary">Manage card</x-button>
    </section>

    <x-future-features />
</x-dashboard-layout>
