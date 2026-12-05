@props(['id', 'action', 'label', 'title', 'message', 'confirmLabel', 'kind' => 'primary', 'method' => 'POST', 'icon' => 'card'])

<div x-data>
    <x-button type="button" :kind="$kind" x-ref="trigger" x-on:click="$refs.dialog.showModal()" aria-haspopup="dialog">{{ $label }}</x-button>

    <dialog id="{{ $id }}" x-ref="dialog" x-on:close="$refs.trigger.focus()" class="rfid-dialog"
        aria-labelledby="{{ $id }}-title" aria-describedby="{{ $id }}-description">
        <div class="flex items-start gap-3">
            <span class="icon-tile tone-orange"><x-icon :name="$icon" /></span>
            <div class="min-w-0">
                <h2 id="{{ $id }}-title" class="panel-title">{{ $title }}</h2>
                <p id="{{ $id }}-description" class="panel-caption">{{ $message }}</p>
            </div>
        </div>
        <form action="{{ $action }}" method="POST" class="mt-5 flex flex-wrap justify-end gap-2">
            @csrf
            {{ $slot }}
            @if ($method !== 'POST')
                @method($method)
            @endif
            <x-button type="button" kind="secondary" x-on:click="$refs.dialog.close()" autofocus>Go back</x-button>
            <x-button type="submit" :kind="$kind">{{ $confirmLabel }}</x-button>
        </form>
    </dialog>
</div>
