@props(['name'])

<span aria-hidden="true" {{ $attributes->class('grid size-10 shrink-0 place-items-center rounded-xl bg-peach font-heading text-sm font-extrabold text-navy') }}>
    {{ str($name)->trim()->explode(' ')->filter()->take(2)->map(fn ($part) => str($part)->substr(0, 1)->upper())->implode('') }}
</span>
