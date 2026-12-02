<form method="POST" action="{{ route('student.tasks.submissions.store', $task) }}" enctype="multipart/form-data"
    class="mt-4 space-y-5" x-data="{ fileName: '' }">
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
        <div class="flex flex-wrap items-center gap-2">
            <input id="attachment" name="attachment" type="file" accept=".pdf,.docx,.jpg,.jpeg,.png,.txt"
                x-ref="attachment" x-on:change="fileName = $event.target.files[0]?.name || ''"
                aria-describedby="attachment-help @error('attachment') attachment-error @enderror"
                @error('attachment') aria-invalid="true" @enderror
                class="w-full min-w-0 max-w-md rounded-xl border border-warm-line p-1.5 text-sm file:mr-3 file:rounded-lg file:bg-orange-soft file:px-3 file:py-2 file:font-bold file:text-navy">
            <button x-cloak x-show="fileName" type="button" class="button-secondary"
                x-on:click="$refs.attachment.value = ''; fileName = ''; $refs.attachment.focus()">Remove file</button>
        </div>
        <p id="attachment-help" class="mt-1.5 text-sm text-muted">PDF, DOCX, JPG, JPEG, PNG, or TXT. Up to 10 MB.</p>
        @error('attachment')
            <p id="attachment-error" role="alert" class="mt-1.5 text-sm font-medium text-red-700">{{ $message }}</p>
        @enderror
    </div>
    <details class="border-t border-warm-line pt-4">
        <summary class="button-primary cursor-pointer">Review submission</summary>
        <div class="mt-3 rounded-xl bg-cream p-4">
            <p class="text-sm font-semibold">Send this attempt to your teacher? Changes will require a new attempt.</p>
            <button type="submit" class="button-primary mt-3">Confirm and submit</button>
        </div>
    </details>
</form>
