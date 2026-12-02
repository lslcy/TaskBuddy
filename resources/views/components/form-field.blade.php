@props(['name', 'label', 'type' => 'text', 'hint' => null, 'value' => null])

@php
    $fieldValue = $type === 'password' ? null : old($name, $value);
    $description = trim(($hint ? $name.'-hint' : '').' '.($errors->has($name) ? $name.'-error' : ''));
@endphp

<div>
    <label for="{{ $name }}" class="mb-2 block text-sm font-semibold">{{ $label }}</label>
    <div class="field-shell" @error($name) data-invalid @enderror>
        <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}"
            @if (is_string($fieldValue) || is_int($fieldValue)) value="{{ $fieldValue }}" @endif
            @if ($description !== '') aria-describedby="{{ $description }}" @endif
            @error($name) aria-invalid="true" @enderror
            {{ $attributes }} required>
    </div>
    @if ($hint)
        <p id="{{ $name }}-hint" class="mt-1.5 text-sm text-muted">{{ $hint }}</p>
    @endif
    @error($name)
        <p id="{{ $name }}-error" role="alert" class="mt-1.5 text-sm font-medium text-red-700">{{ $message }}</p>
    @enderror
</div>
