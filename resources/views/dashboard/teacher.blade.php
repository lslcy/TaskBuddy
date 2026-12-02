<x-dashboard-layout title="Teacher dashboard">
    <x-dashboard-overview :sections="[
        ['Rewards & dispenser', 'gift', 'Manage rewards and view the dispenser when those features are added.'],
    ]">
        Open <a href="{{ route('teacher.students.index') }}" class="font-bold text-navy underline underline-offset-3">Students</a>
        to manage your classroom roster.

        <x-slot:summary>
            <section aria-label="Task summary" class="mt-6 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-warm-line bg-white p-5">
                <div class="flex items-center gap-3">
                    <span class="grid size-10 place-items-center rounded-xl bg-orange-soft"><x-icon name="tasks" /></span>
                    <div>
                        <p class="text-sm font-semibold text-muted">Your tasks</p>
                        <p class="text-xl font-extrabold">{{ $taskCount }}</p>
                    </div>
                </div>
                <a href="{{ route('teacher.tasks.index') }}" class="button-primary">Manage Tasks</a>
            </section>
            <section aria-labelledby="review-summary" class="mt-5 rounded-2xl border border-warm-line bg-white p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="review-summary" class="text-xl font-extrabold">Submissions</h2>
                    <a href="{{ route('teacher.approvals.index') }}" class="button-secondary">Open Approvals</a>
                </div>
                <dl class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
                    @foreach (['pending' => 'Pending submissions', 'approved' => 'Approved submissions', 'revision_required' => 'Assignments requiring revision'] as $key => $label)
                        <div class="rounded-xl bg-cream p-3">
                            <dt class="text-sm font-semibold text-muted">{{ $label }}</dt>
                            <dd class="mt-1 text-xl font-extrabold">{{ $counts[$key] }}</dd>
                        </div>
                    @endforeach
                </dl>
                <h3 class="mt-5 font-bold">Recent submission activity</h3>
                @if ($recent->isEmpty())
                    <p class="mt-2 text-sm text-muted">No student work has been submitted yet.</p>
                @else
                    <ul class="mt-2 divide-y divide-warm-line">
                        @foreach ($recent as $submission)
                            @php($submitted = $submission->submitted_at->setTimezone(\App\Models\Task::ACADEMIC_TIMEZONE))
                            <li>
                                <a href="{{ route('teacher.approvals.show', $submission) }}" class="flex flex-wrap items-center justify-between gap-2 rounded-lg py-2.5 text-sm hover:bg-cream">
                                    <span class="min-w-0 wrap-anywhere"><strong>{{ $submission->assignment->student->name }}</strong> · {{ $submission->assignment->task->title }}</span>
                                    <time class="text-muted" datetime="{{ $submitted->toIso8601String() }}">{{ $submitted->format('M j, g:i A') }}</time>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </x-slot:summary>
    </x-dashboard-overview>
</x-dashboard-layout>
