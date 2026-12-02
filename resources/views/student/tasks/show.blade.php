<x-dashboard-layout title="Task details">
    <div class="mt-5">
        <a href="{{ route('student.tasks.index') }}" class="text-sm font-bold text-navy underline underline-offset-3">Back to My Tasks</a>
    </div>

    <x-task-details :task="$task" :status="$task->studentStatus()" :teacher-name="$task->teacher->name" />

    <section class="mt-5 rounded-3xl border border-warm-line bg-white p-5 sm:p-7" aria-labelledby="submit-work">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="submit-work" class="text-xl font-extrabold">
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
            <p class="mt-3 text-sm text-muted">{{ $blocked }}</p>
        @else
            @include('student.tasks.submission-form')
        @endif
    </section>

    <section class="mt-6" aria-labelledby="submission-history">
        <h2 id="submission-history" class="text-xl font-extrabold">Submission history</h2>
        <div class="mt-3 space-y-3">
            @forelse ($submissions as $submission)
                <x-submission-attempt :submission="$submission" download-route="student.submissions.attachment" />
            @empty
                <p class="rounded-2xl border border-warm-line bg-white p-5 text-sm text-muted">No attempts have been submitted for this task.</p>
            @endforelse
            {{ $submissions->links() }}
        </div>
    </section>
</x-dashboard-layout>
