<form method="POST" action="{{ route('student.tasks.submissions.store', $task) }}" enctype="multipart/form-data"
    class="mt-4 space-y-5" x-data="submissionUpload" x-on:submit="submitting = true"
    x-on:pageshow.window="submitting = false">
    @csrf
    <p class="text-sm text-muted">Write an answer, attach one file, or do both.</p>
    <div>
        <label for="answer_text" class="mb-2 block text-sm font-bold">Written answer</label>
        <textarea id="answer_text" name="answer_text" rows="6" maxlength="16000"
            @error('answer_text') aria-invalid="true" aria-describedby="answer-error" @enderror
            class="block w-full rounded-xl border border-warm-line p-3.5 focus:border-orange focus:ring-2 focus:ring-orange/30 focus:outline-none">{{ is_string(old('answer_text')) ? old('answer_text') : '' }}</textarea>
        @error('answer_text')
            <p id="answer-error" role="alert" class="mt-1.5 text-sm font-medium text-red-700">{{ $message }}</p>
        @enderror
    </div>
    <div>
        <label for="attachment" class="mb-2 block text-sm font-bold">Attachment</label>
        <div class="drop-zone" x-bind:class="{ 'drop-zone-active': dragging }"
            x-on:dragenter.prevent="dragging = true" x-on:dragover.prevent
            x-on:dragleave="if (!$el.contains($event.relatedTarget)) dragging = false" x-on:drop.prevent="drop($event)">
            <div class="mb-3 flex items-center gap-3">
                <span class="icon-tile tone-orange"><x-icon name="upload" /></span>
                <div>
                    <p class="text-sm font-bold">Drop a file here or browse</p>
                    <p id="attachment-help" class="mt-0.5 text-xs text-muted">PDF, DOCX, JPG, JPEG, PNG, or TXT. Up to 10 MB.</p>
                </div>
            </div>
            <input id="attachment" name="attachment" type="file" accept=".pdf,.docx,.jpg,.jpeg,.png,.txt"
                x-ref="attachment" x-on:change="choose()"
                aria-describedby="attachment-help @error('attachment') attachment-error @enderror"
                @error('attachment') aria-invalid="true" @enderror
                class="w-full min-w-0 rounded-xl bg-white p-1.5 text-sm file:mr-3 file:min-h-10 file:cursor-pointer file:rounded-lg file:bg-orange-soft file:px-3 file:font-bold file:text-navy">
        </div>
        <p x-cloak x-show="dropError" x-text="dropError" role="alert" class="mt-2 text-sm font-medium text-red-700"></p>
        <div x-cloak x-show="file" class="mt-2 flex flex-wrap items-center gap-2.5 rounded-xl border border-warm-line bg-white p-2.5">
            <span class="icon-tile tone-blue"><x-icon name="file" /></span>
            <p aria-live="polite" class="min-w-0 flex-1 basis-28 text-sm">
                <span class="block font-bold wrap-anywhere" x-text="file?.name"></span>
                <span class="text-muted" x-text="fileSize"></span>
            </p>
            <x-button type="button" kind="secondary" x-on:click="remove()">Remove file</x-button>
        </div>
        @error('attachment')
            <p id="attachment-error" role="alert" class="mt-1.5 text-sm font-medium text-red-700">{{ $message }}</p>
        @enderror
    </div>
    <details class="border-t border-warm-line pt-4">
        <summary class="button-primary cursor-pointer">Review submission</summary>
        <div class="mt-3 rounded-xl bg-cream p-4">
            <p class="text-sm font-semibold">Send this attempt to your teacher? Changes will require a new attempt.</p>
            <x-button type="submit" class="mt-3" x-bind:disabled="submitting">
                <span x-show="!submitting">Confirm and submit</span>
                <span x-cloak x-show="submitting" role="status">Submitting…</span>
            </x-button>
        </div>
    </details>
</form>
