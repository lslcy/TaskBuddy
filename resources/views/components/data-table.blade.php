@props(['caption'])

<div {{ $attributes->class('table-frame') }}>
    <table class="data-table">
        <caption class="sr-only">{{ $caption }}</caption>
        {{ $slot }}
    </table>
</div>
