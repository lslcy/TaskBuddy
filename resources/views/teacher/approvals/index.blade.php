<x-dashboard-layout title="Approvals" description="Review student work, leave feedback, and approve completed assignments.">
    <section class="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-3" aria-label="Submission attempt totals">
        @foreach (\App\SubmissionStatus::cases() as $option)
            @php([$icon, $tone] = match ($option) {
                \App\SubmissionStatus::Pending => ['history', 'orange'],
                \App\SubmissionStatus::Approved => ['approval', 'green'],
                \App\SubmissionStatus::RevisionRequired => ['write', 'purple'],
            })
            <x-stat-card :label="$option->label()" :value="$counts[$option->value] ?? 0" :icon="$icon" :tone="$tone" />
        @endforeach
    </section>

    <section class="surface overflow-hidden" aria-labelledby="submissions-heading">
        <div class="dashboard-panel border-b border-warm-line">
            <h2 id="submissions-heading" class="panel-title">Submission queue</h2>
            <form method="GET" action="{{ route('teacher.approvals.index') }}" class="mt-4 flex flex-wrap items-end gap-2">
                <div class="min-w-0 flex-1 basis-48">
                    <label for="submission-search" class="sr-only">Search submissions</label>
                    <div class="field-shell">
                        <x-icon name="search" />
                        <input id="submission-search" name="search" type="search" maxlength="255" value="{{ $search }}"
                            placeholder="Student name, number, task, or subject">
                    </div>
                </div>
                <div>
                    <label for="submission-status" class="sr-only">Submission status</label>
                    <select id="submission-status" name="status"
                        class="min-h-12 rounded-xl border border-warm-line bg-white px-3 text-sm font-bold focus-visible:outline-2 focus-visible:outline-orange">
                        <option value="">All statuses</option>
                        @foreach (\App\SubmissionStatus::cases() as $option)
                            <option value="{{ $option->value }}" @selected($option === $status)>{{ $option->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="button-secondary">Search</button>
                @if ($search !== '' || $status)
                    <a href="{{ route('teacher.approvals.index') }}" class="button-secondary">Clear</a>
                @endif
            </form>
            @if ($search !== '' || $status)
                <p role="status" class="mt-2 text-sm text-muted">{{ $submissions->total() }} {{ str('match')->plural($submissions->total()) }}</p>
            @endif
        </div>

        @if ($submissions->isEmpty())
            @if ($submissions->total() > 0)
                <x-empty-state title="No submissions on this page.">
                    <x-button :href="$submissions->url(1)" kind="secondary">Back to first page</x-button>
                </x-empty-state>
            @elseif ($search !== '' || $status)
                <x-empty-state title="No submissions match these filters." />
            @else
                <x-empty-state title="No submissions yet." message="Student work will appear here when it is submitted." />
            @endif
        @else
            <ul class="divide-y divide-warm-line">
                @foreach ($submissions as $submission)
                    @php($submitted = $submission->submitted_at->setTimezone(\App\Models\Task::ACADEMIC_TIMEZONE))
                    <li>
                        <a href="{{ route('teacher.approvals.show', $submission) }}"
                            class="grid gap-2 px-5 py-4 hover:bg-cream focus-visible:outline-2 focus-visible:-outline-offset-2
                                focus-visible:outline-navy md:grid-cols-[minmax(0,1fr)_auto_11rem] md:items-center md:gap-5">
                            <div class="flex min-w-0 items-start gap-2.5">
                                <x-avatar :name="$submission->assignment->student->name" />
                                <div class="min-w-0">
                                <p class="font-bold wrap-anywhere">{{ $submission->assignment->student->name }}</p>
                                <p class="mt-1 text-sm text-muted wrap-anywhere">{{ $submission->assignment->task->title }} · {{ $submission->assignment->task->subject }}</p>
                                @if ($submission->assignment->student->studentProfile)
                                    <p class="text-sm text-muted">{{ $submission->assignment->student->studentProfile->student_number }}</p>
                                @endif
                                </div>
                            </div>
                            <x-task-status :status="$submission->status->label()" />
                            <div class="text-sm text-muted md:text-right">
                                <p>Attempt {{ $submission->attempt_number }}</p>
                                <time datetime="{{ $submitted->toIso8601String() }}">{{ $submitted->format('M j, Y g:i A') }}</time>
                            </div>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($submissions->hasPages())
            <div class="border-t border-warm-line p-4 sm:p-5">{{ $submissions->links() }}</div>
        @endif
    </section>
</x-dashboard-layout>
