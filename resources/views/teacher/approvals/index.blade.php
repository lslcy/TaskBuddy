<x-dashboard-layout title="Approvals">
    <section class="dashboard-hero mt-6 rounded-3xl border border-warm-line p-5 sm:px-7" aria-label="Submission attempt totals">
        <dl class="grid grid-cols-2 gap-4 sm:grid-cols-3">
            @foreach (\App\SubmissionStatus::cases() as $option)
                <div>
                    <dt class="text-sm font-semibold text-muted">{{ $option->label() }}</dt>
                    <dd class="mt-0.5 text-2xl leading-tight font-extrabold">{{ $counts[$option->value] ?? 0 }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    <section class="mt-6 overflow-hidden rounded-3xl border border-warm-line bg-white" aria-label="Submission attempts">
        <div class="border-b border-warm-line p-4 sm:p-5">
            <form method="GET" action="{{ route('teacher.approvals.index') }}" class="flex flex-wrap items-end gap-2">
                <div class="min-w-0 flex-1 basis-48">
                    <label for="submission-search" class="sr-only">Search submissions</label>
                    <div class="field-shell">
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
            <div class="px-5 py-12 text-center">
                <span class="mx-auto grid size-12 place-items-center rounded-2xl bg-orange-soft"><x-icon name="approval" /></span>
                @if ($submissions->total() > 0)
                    <h2 class="mt-4 text-lg font-extrabold">No submissions on this page.</h2>
                    <a href="{{ $submissions->url(1) }}" class="button-secondary mt-4">Back to first page</a>
                @elseif ($search !== '' || $status)
                    <h2 class="mt-4 text-lg font-extrabold">No submissions match these filters.</h2>
                @else
                    <h2 class="mt-4 text-lg font-extrabold">No submissions yet.</h2>
                    <p class="mt-1 text-sm text-muted">Student work will appear here when it is submitted.</p>
                @endif
            </div>
        @else
            <ul class="divide-y divide-warm-line">
                @foreach ($submissions as $submission)
                    @php($submitted = $submission->submitted_at->setTimezone(\App\Models\Task::ACADEMIC_TIMEZONE))
                    <li>
                        <a href="{{ route('teacher.approvals.show', $submission) }}"
                            class="grid gap-2 px-5 py-4 hover:bg-cream focus-visible:outline-2 focus-visible:-outline-offset-2
                                focus-visible:outline-navy md:grid-cols-[minmax(0,1fr)_auto_11rem] md:items-center md:gap-5">
                            <div class="min-w-0">
                                <p class="font-bold wrap-anywhere">{{ $submission->assignment->student->name }}</p>
                                <p class="mt-1 text-sm text-muted wrap-anywhere">{{ $submission->assignment->task->title }} · {{ $submission->assignment->task->subject }}</p>
                                @if ($submission->assignment->student->studentProfile)
                                    <p class="text-sm text-muted">{{ $submission->assignment->student->studentProfile->student_number }}</p>
                                @endif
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
