@props(['submission', 'downloadRoute', 'showElapsed' => false])

@php
    $submitted = $submission->submitted_at->setTimezone(\App\Models\Task::ACADEMIC_TIMEZONE);
    $reviewed = $submission->reviewed_at?->setTimezone(\App\Models\Task::ACADEMIC_TIMEZONE);
@endphp

<article class="surface dashboard-panel">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <h3 class="text-lg font-extrabold">Attempt {{ $submission->attempt_number }}</h3>
            <p class="mt-1 text-sm text-muted">
                Submitted <time datetime="{{ $submitted->toIso8601String() }}">{{ $submitted->format('M j, Y \a\t g:i A') }}</time>
                <span class="whitespace-nowrap">Asia/Manila</span>
            </p>
            @if ($showElapsed)
                <p class="mt-2 inline-flex items-center gap-1.5 rounded-lg bg-cream px-2.5 py-1.5 text-sm font-semibold">
                    <x-icon name="history" class="size-4 shrink-0" /> Time from assignment to submission: {{ $submission->elapsed() }}
                </p>
            @endif
        </div>
        <x-task-status :status="$submission->status->label()" />
    </header>

    @if ($submission->answer_text !== null)
        <h4 class="mt-4 text-sm font-bold">Written answer</h4>
        <p class="mt-2 rounded-xl bg-cream p-4 text-sm leading-relaxed wrap-anywhere whitespace-pre-wrap">{{ $submission->answer_text }}</p>
    @endif

    @if ($submission->attachment_original_name !== null)
        <a href="{{ route($downloadRoute, $submission) }}"
            class="mt-4 flex items-center gap-2.5 rounded-xl border border-warm-line bg-cream p-2.5 text-sm hover:border-orange">
            <span class="icon-tile tone-blue"><x-icon name="file" /></span>
            <span class="min-w-0 flex-1 font-bold wrap-anywhere">
                Download {{ $submission->attachment_original_name }}
            </span>
            <x-icon name="download" class="size-4 shrink-0" />
        </a>
    @endif

    @if ($reviewed)
        <div @class(['mt-4 rounded-xl border border-warm-line p-4', 'bg-red-50' => $submission->status === \App\SubmissionStatus::RevisionRequired, 'bg-green-50' => $submission->status === \App\SubmissionStatus::Approved])>
            <p class="text-sm text-muted">Reviewed <time datetime="{{ $reviewed->toIso8601String() }}">{{ $reviewed->format('M j, Y \a\t g:i A') }}</time> Asia/Manila</p>
            @if ($submission->feedback !== null)
                <h4 class="mt-3 text-sm font-bold">Teacher feedback</h4>
                <p class="mt-1 text-sm leading-relaxed wrap-anywhere whitespace-pre-wrap">{{ $submission->feedback }}</p>
            @endif
        </div>
    @endif

    @if ($submission->status === \App\SubmissionStatus::Approved)
        @if ($submission->pointTransaction)
            <div class="mt-4 rounded-xl bg-orange-soft p-4">
                <p class="flex items-center gap-2 text-sm font-extrabold"><x-icon name="star" /> {{ $submission->pointTransaction->amount }} points credited</p>
                <x-points-breakdown :scoring="$submission->pointTransaction->scoring" :amount="$submission->pointTransaction->amount" />
            </div>
        @else
            <p class="mt-4 text-sm font-semibold text-muted">This approval has no recorded point award.</p>
        @endif
    @endif
</article>
