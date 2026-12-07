@props([
    'label',
    'name',
    'id' => null,
    'type' => 'text',
    'error' => null,
    'hint' => null,
])

@php
    $id ??= $name;
    $describedBy = trim(($hint ? $id.'-hint ' : '').($error ? $id.'-error' : ''));
@endphp

<div @class(['comelo-field', 'has-error' => filled($error)])>
    <label for="{{ $id }}" class="comelo-field__label">{{ $label }}</label>
    <div class="comelo-field__well">
        <input
            type="{{ $type }}"
            id="{{ $id }}"
            name="{{ $name }}"
            @if ($error) aria-invalid="true" @endif
            @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->class(['comelo-field__input']) }}
        >
    </div>
    @if ($hint)
        <p id="{{ $id }}-hint" class="comelo-field__hint">{{ $hint }}</p>
    @endif
    @if ($error)
        <p id="{{ $id }}-error" class="comelo-field__error">{{ $error }}</p>
    @endif
</div>
