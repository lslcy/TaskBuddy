@props(['message'])

<div class="notification" role="status" x-data="{ shown: true }" x-show="shown" x-transition.opacity>
    <x-icon name="approval" />
    <span>{{ $message }}</span>
    <button x-cloak class="icon-button ms-auto" type="button" aria-label="Dismiss notification" x-on:click="shown = false">
        <x-icon name="close" class="size-4" />
    </button>
</div>
