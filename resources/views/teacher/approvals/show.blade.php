@php
    $assignment = $submission->assignment;
    $decision = old('decision') === 'revision_required' ? 'revision_required' : 'approved';
@endphp

<x-dashboard-layout title="Review submission">
    <div class="dashboard-hero flex flex-wrap items-start justify-between gap-3 rounded-3xl border border-warm-line p-5 sm:p-7">
        <div class="min-w-0">
            <p class="text-sm font-semibold text-muted wrap-anywhere">{{ $assignment->task->subject }}</p>
            <h2 class="mt-1 text-2xl font-extrabold wrap-anywhere">{{ $assignment->task->title }}</h2>
            <div class="mt-3 flex items-center gap-2.5">
                <x-avatar :name="$assignment->student->name" />
                <p class="min-w-0 text-sm wrap-anywhere">
                <span class="font-bold">{{ $assignment->student->name }}</span>
                @if ($assignment->student->studentProfile)
                    <span class="text-muted">· {{ $assignment->student->studentProfile->student_number }}</span>
                @endif
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <span class="text-xs font-semibold text-muted">Task status</span>
            <x-task-status :status="$assignment->task->status->label()" />
        </div>
    </div>

    <div @class(['mt-4 grid items-start gap-4', 'xl:grid-cols-[minmax(0,1.45fr)_minmax(0,1fr)]' => $potential || $pointsError || $errors->has('points')])>
        <x-submission-attempt :submission="$submission" download-route="teacher.approvals.attachment" :show-elapsed="true" />

    @if ($potential || $pointsError || $errors->has('points'))
    <div class="space-y-3">
    @if ($potential)
        <section class="surface dashboard-panel bg-cream" aria-label="Potential point award">
            <h2 class="panel-title flex items-center gap-2.5"><span class="icon-tile tone-gold"><x-icon name="star" /></span> Potential award: {{ $potential->amount }} points</h2>
            <p class="mt-1 text-sm text-muted">Points are credited when you approve this attempt.</p>
            <x-points-breakdown :scoring="$potential->scoring" :amount="$potential->amount" />
        </section>
    @elseif ($pointsError)
        <p class="mt-4 rounded-xl bg-red-50 p-4 text-sm font-semibold text-red-800" role="alert">{{ $pointsError }}</p>
    @endif
    @error('points')
        <p class="mt-4 rounded-xl bg-red-50 p-4 text-sm font-semibold text-red-800" role="alert">{{ $message }}</p>
    @enderror
    </div>
    @endif
    </div>

    @if ($canReview)
        <form method="POST" action="{{ route('teacher.approvals.update', $submission) }}"
            class="surface dashboard-panel mt-5 space-y-5" x-data="{ decision: @js($decision), saving: false }"
            x-on:submit="saving = true" x-on:pageshow.window="saving = false">
            @csrf
            @method('PATCH')
            <fieldset>
                <legend class="mb-3 text-lg font-extrabold">Review decision</legend>
                <div class="grid gap-2 sm:grid-cols-2">
                    <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-green-200 bg-green-50 p-3 text-sm font-semibold has-checked:ring-2 has-checked:ring-green-700">
                        <input type="radio" name="decision" value="approved" x-model="decision" @checked($decision === 'approved') class="accent-orange" required>
                        <x-icon name="approval" class="size-4 text-green-800" />
                        Approve submission
                    </label>
                    <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-orange-200 bg-orange-50 p-3 text-sm font-semibold has-checked:ring-2 has-checked:ring-orange-700">
                        <input type="radio" name="decision" value="revision_required" x-model="decision" @checked($decision === 'revision_required') class="accent-orange" required>
                        <x-icon name="write" class="size-4 text-orange-800" />
                        Return for revision
                    </label>
                </div>
                @error('decision')
                    <p role="alert" class="mt-2 text-sm text-red-700">{{ $message }}</p>
                @enderror
            </fieldset>

            <div>
                <label for="feedback" class="mb-2 block text-sm font-bold">Feedback</label>
                <textarea id="feedback" name="feedback" rows="4" maxlength="8000" x-bind:required="decision === 'revision_required'"
                    aria-describedby="feedback-help @error('feedback') feedback-error @enderror"
                    @error('feedback') aria-invalid="true" @enderror
                    class="block w-full rounded-xl border border-warm-line p-3.5 focus:border-orange focus:ring-2 focus:ring-orange/30 focus:outline-none">{{ is_string(old('feedback')) ? old('feedback') : '' }}</textarea>
                <p id="feedback-help" class="mt-1.5 text-sm text-muted">Feedback is required when requesting a revision.</p>
                @error('feedback')
                    <p id="feedback-error" role="alert" class="mt-1.5 text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>
            <details class="border-t border-warm-line pt-4">
                <summary class="button-primary cursor-pointer">Review and confirm</summary>
                <div class="mt-3 rounded-xl bg-cream p-4">
                    <p class="text-sm font-semibold">Send this decision to the student?</p>
                    <x-button type="submit" class="mt-3" x-bind:disabled="saving">
                        <span x-show="!saving">Confirm decision</span>
                        <span x-cloak x-show="saving" role="status">Saving…</span>
                    </x-button>
                </div>
            </details>
        </form>
    @endif

    @if ($previous->total() > 0)
        <section class="surface dashboard-panel mt-5" aria-labelledby="earlier-attempts">
            <h2 id="earlier-attempts" class="panel-title">Previous attempts</h2>
            <ul class="mt-2 divide-y divide-warm-line">
                @foreach ($previous as $attempt)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2.5">
                        <a href="{{ route('teacher.approvals.show', $attempt) }}" class="text-sm font-bold underline underline-offset-3">View attempt {{ $attempt->attempt_number }}</a>
                        <x-task-status :status="$attempt->status->label()" />
                    </li>
                @endforeach
            </ul>
            {{ $previous->links() }}
        </section>
    @endif

</x-dashboard-layout>
