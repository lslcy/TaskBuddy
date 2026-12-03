<x-dashboard-layout title="Task details">
    <x-task-details :task="$task" :status="$task->studentStatus()" :teacher-name="$task->teacher->name" />

    <section class="surface dashboard-panel mt-5" aria-labelledby="submit-work">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="submit-work" class="panel-title flex items-center gap-2.5">
                <span class="icon-tile tone-orange"><x-icon name="upload" /></span>
                @if ($blocked)
                    Submission status
                @elseif ($assignment->latestSubmission?->status === \App\SubmissionStatus::RevisionRequired)
                    Submit a revision
                @else
                    Submit work
                @endif
            </h2>
            @if ($assignment->latestSubmission)
                <x-task-status :status="$assignment->latestSubmission->status->label()" />
            @endif
        </div>

        @error('submission')
            <p role="alert" class="mt-3 text-sm font-bold text-red-800">{{ $message }}</p>
        @enderror

        @if ($blocked)
            <p class="mt-3 rounded-xl bg-cream p-3.5 text-sm text-muted">{{ $blocked }}</p>
        @else
            @include('student.tasks.submission-form')
        @endif
    </section>

    <section class="mt-6" aria-labelledby="submission-history">
        <h2 id="submission-history" class="panel-title">Submission history</h2>
        <div @class(['mt-3', 'timeline' => $submissions->isNotEmpty()])>
            @forelse ($submissions as $submission)
                <x-submission-attempt :submission="$submission" download-route="student.submissions.attachment" />
            @empty
                <x-empty-state class="surface" title="No attempts have been submitted for this task." />
            @endforelse
            {{ $submissions->links() }}
        </div>
    </section>
</x-dashboard-layout>
