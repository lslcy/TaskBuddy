@php
    $editing = $task !== null;
    $instructions = old('description', $task?->description);
    $audience = old('audience', $task?->draft_student_ids === null ? 'all' : 'selected') === 'selected' ? 'selected' : 'all';
    $selectedIds = old('student_ids', $task?->draft_student_ids ?? []);
    $selectedIds = is_array($selectedIds) ? $selectedIds : [];
    $previewMin = old('minimum_points', $task?->minimum_points ?? 0);
    $previewMax = old('maximum_points', $task?->maximum_points);
@endphp

<x-dashboard-layout :title="$editing ? 'Edit Draft' : 'Create Task'" description="Prepare an assignment for your class. Students receive it when you publish.">
    <form method="POST" action="{{ $editing ? route('teacher.tasks.update', $task) : route('teacher.tasks.store') }}"
        class="max-w-4xl space-y-4">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <x-form-section title="Task information" icon="book">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-form-field name="title" label="Task title" maxlength="255" :value="$task?->title" />
                <x-form-field name="subject" label="Subject" maxlength="255" :value="$task?->subject" />
            </div>
        </x-form-section>

        <x-form-section title="Instructions" icon="write" description="Tell students what to complete and what to submit.">
            <label for="description" class="sr-only">Instructions</label>
            <textarea id="description" name="description" rows="5" maxlength="16000" required
                @error('description') aria-invalid="true" aria-describedby="description-error" @enderror
                class="block w-full rounded-xl border border-warm-line p-3.5 focus:border-orange focus:ring-2 focus:ring-orange/30 focus:outline-none
                    aria-invalid:border-red-500">{{ is_string($instructions) ? $instructions : '' }}</textarea>
            @error('description')
                <p id="description-error" role="alert" class="mt-1.5 text-sm font-medium text-red-700">{{ $message }}</p>
            @enderror
        </x-form-section>

        <x-form-section title="Point configuration" icon="star">
            <div x-data="{ minimum: @js(is_numeric($previewMin) ? (int) $previewMin : ''), maximum: @js(is_numeric($previewMax) ? (int) $previewMax : '') }">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-form-field name="maximum_points" label="Maximum points" type="number" min="1" max="4294967295" step="1"
                    :value="$task?->maximum_points" x-model.number="maximum" />
                <x-form-field name="minimum_points" label="Minimum points" type="number" min="0" max="4294967295" step="1"
                    :value="$task?->minimum_points ?? 0" x-model.number="minimum" />
            </div>
            <div x-cloak x-show="Number.isInteger(minimum) && Number.isInteger(maximum) && minimum >= 0 && maximum >= Math.max(1, minimum) && maximum <= 4294967295"
                class="mt-4 rounded-xl border border-warm-line bg-cream p-3.5 sm:p-4">
                <p class="text-sm font-bold">Illustrative scoring preview</p>
                <p class="mt-1 text-sm text-muted">Actual points are calculated when work is approved.</p>
                <dl class="mt-3 grid grid-cols-3 gap-2 text-xs text-muted">
                    <div><dt>Start</dt><dd class="mt-1 font-bold text-navy wrap-anywhere" x-text="Number(maximum).toLocaleString()"></dd></div>
                    <div><dt>Halfway</dt><dd class="mt-1 font-bold text-navy wrap-anywhere" x-text="Math.round((maximum + minimum) / 2).toLocaleString()"></dd></div>
                    <div><dt>Deadline</dt><dd class="mt-1 font-bold text-navy wrap-anywhere" x-text="Number(minimum).toLocaleString()"></dd></div>
                </dl>
            </div>
            </div>
        </x-form-section>

        <x-form-section title="Deadline" icon="calendar">
            <div class="max-w-sm">
                <x-form-field name="deadline_at" label="Due date and time" type="datetime-local" hint="Enter the date and time in Asia/Manila."
                    :value="$task?->localDeadline()->format('Y-m-d\TH:i')" />
            </div>
        </x-form-section>

        <x-form-section title="Student assignment" icon="users">
        <fieldset x-data="{ audience: @js($audience) }">
            <legend class="mb-2 text-sm font-bold">Assign to</legend>
            <div class="grid gap-2 sm:grid-cols-2">
                <label class="flex cursor-pointer items-center gap-3 rounded-xl bg-cream p-3 text-sm font-semibold">
                    <input name="audience" type="radio" value="all" x-model="audience" @checked($audience === 'all')
                        class="size-4 shrink-0 accent-orange" required>
                    All students on my roster
                </label>
                <label class="flex cursor-pointer items-center gap-3 rounded-xl bg-cream p-3 text-sm font-semibold">
                    <input name="audience" type="radio" value="selected" x-model="audience" @checked($audience === 'selected')
                        class="size-4 shrink-0 accent-orange" required>
                    Selected students
                </label>
            </div>
            @error('audience')
                <p role="alert" class="mt-2 text-sm font-medium text-red-700">{{ $message }}</p>
            @enderror
            <p class="mt-3 text-sm text-muted">Students receive the task when you publish it.</p>

            <fieldset x-show="audience === 'selected'" x-bind:disabled="audience !== 'selected'" class="mt-4">
                <legend class="mb-2 text-sm font-bold">Roster students</legend>
                @if ($students->isEmpty())
                    <p class="text-sm text-muted">Your roster is empty. Add students before choosing recipients.</p>
                @else
                    <div class="grid max-h-56 gap-2 overflow-y-auto rounded-xl border border-warm-line p-2 sm:grid-cols-2">
                        @foreach ($students as $student)
                            <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg px-2 py-1.5 hover:bg-cream">
                                <input name="student_ids[]" type="checkbox" value="{{ $student->id }}"
                                    @checked(in_array($student->id, $selectedIds)) class="size-4 shrink-0 accent-orange">
                                <span class="min-w-0 text-sm font-semibold wrap-anywhere">
                                    {{ $student->name }}
                                    @if ($student->studentProfile)
                                        <span class="block text-xs font-normal text-muted">{{ $student->studentProfile->student_number }}</span>
                                    @endif
                                </span>
                            </label>
                        @endforeach
                    </div>
                @endif
            </fieldset>
            @error('student_ids')
                <p role="alert" class="mt-2 text-sm font-medium text-red-700">{{ $message }}</p>
            @enderror
            @error('student_ids.*')
                <p role="alert" class="mt-2 text-sm font-medium text-red-700">{{ $message }}</p>
            @enderror
        </fieldset>
        </x-form-section>

        <div class="flex flex-wrap gap-3">
            <x-button type="submit">Save Draft</x-button>
            <x-button :href="$editing ? route('teacher.tasks.show', $task) : route('teacher.tasks.index')" kind="secondary">Cancel</x-button>
        </div>
    </form>
</x-dashboard-layout>
