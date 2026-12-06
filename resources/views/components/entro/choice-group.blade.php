@props([
    'name',
    'options' => [],
    'value' => null,
    'label' => null,
    'id' => null,
    'error' => null,
])

@php
    $id ??= $name;
    $describedBy = $error ? $id.'-error' : null;
@endphp

<div @class(['entro-choice', 'has-error' => filled($error)])>
    <div
        class="entro-choice__group"
        role="radiogroup"
        @if ($label) aria-labelledby="{{ $id }}-label" @endif
        @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
    >
        @if ($label)
            <span id="{{ $id }}-label" class="entro-field__label entro-choice__label">{{ $label }}</span>
        @endif
        <div class="entro-choice__options">
            @foreach ($options as $optionValue => $optionLabel)
                <label class="entro-choice__option">
                    <input
                        type="radio"
                        name="{{ $name }}"
                        value="{{ $optionValue }}"
                        @checked((string) $optionValue === (string) $value)
                        @if ($error) aria-invalid="true" @endif
                        {{ $attributes->class(['entro-choice__input']) }}
                    >
                    <span class="entro-choice__face">{{ $optionLabel }}</span>
                </label>
            @endforeach
        </div>
    </div>
    @if ($error)
        <p id="{{ $id }}-error" class="entro-field__error">{{ $error }}</p>
    @endif
</div>
