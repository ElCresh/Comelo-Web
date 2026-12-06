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

<div @class(['entro-field', 'has-error' => filled($error)])>
    <label for="{{ $id }}" class="entro-field__label">{{ $label }}</label>
    <div class="entro-field__well">
        <input
            type="{{ $type }}"
            id="{{ $id }}"
            name="{{ $name }}"
            @if ($error) aria-invalid="true" @endif
            @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->class(['entro-field__input']) }}
        >
    </div>
    @if ($hint)
        <p id="{{ $id }}-hint" class="entro-field__hint">{{ $hint }}</p>
    @endif
    @if ($error)
        <p id="{{ $id }}-error" class="entro-field__error">{{ $error }}</p>
    @endif
</div>
