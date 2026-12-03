@props(['id', 'label', 'title', 'message', 'confirmLabel'])

<div class="flex flex-wrap gap-2">
    <x-button type="button" icon="approval" x-ref="review"
        x-on:click="if ($el.form.reportValidity()) $refs.confirmation.showModal()" aria-haspopup="dialog">{{ $label }}</x-button>
    <x-button :href="route('teacher.rewards.index')" kind="secondary">Back to inventory</x-button>
</div>

<dialog id="{{ $id }}" x-ref="confirmation" x-on:close="$refs.review.focus()" class="rfid-dialog"
    aria-labelledby="{{ $id }}-title" aria-describedby="{{ $id }}-message">
    <div class="flex items-start gap-3">
        <span class="icon-tile tone-orange"><x-icon name="dispenser" /></span>
        <div>
            <h2 id="{{ $id }}-title" class="panel-title">{{ $title }}</h2>
            <p id="{{ $id }}-message" class="panel-caption">{{ $message }}</p>
        </div>
    </div>
    <div class="mt-5 flex flex-wrap justify-end gap-2">
        <x-button type="button" kind="secondary" x-on:click="$refs.confirmation.close()" autofocus>Go back</x-button>
        <x-button type="submit">{{ $confirmLabel }}</x-button>
    </div>
</dialog>
