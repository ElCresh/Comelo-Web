@props([
    'name',
    'label',
    'checked' => false,
    'id' => null,
    'hint' => null,
    'error' => null,
])

@php
    $id ??= $name;
    $describedBy = trim(($hint ? $id.'-hint ' : '').($error ? $id.'-error' : ''));
@endphp

<div @class(['entro-switch', 'has-error' => filled($error)]) x-data x-on:change="$refs.control.setAttribute('aria-checked', $refs.control.checked ? 'true' : 'false')">
    <label class="entro-switch__row" for="{{ $id }}">
        <span class="entro-switch__label">{{ $label }}</span>
        <input
            type="checkbox"
            role="switch"
            id="{{ $id }}"
            name="{{ $name }}"
            x-ref="control"
            aria-checked="{{ $checked ? 'true' : 'false' }}"
            @checked($checked)
            @if ($error) aria-invalid="true" @endif
            @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->class(['entro-switch__input', 'entro-focus']) }}
        >
        <span class="entro-switch__track" aria-hidden="true"><span class="entro-switch__knob"></span></span>
    </label>
    @if ($hint)
        <p id="{{ $id }}-hint" class="entro-field__hint">{{ $hint }}</p>
    @endif
    @if ($error)
        <p id="{{ $id }}-error" class="entro-field__error">{{ $error }}</p>
    @endif
</div>
