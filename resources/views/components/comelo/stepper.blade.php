@props([
    'label',
    'name',
    'id' => null,
    'value' => null,
    'min' => 1,
    'max' => null,
    'error' => null,
    'hint' => null,
])

@php
    $id ??= $name;
    $describedBy = trim(($hint ? $id.'-hint ' : '').($error ? $id.'-error' : ''));

    // The buttons change the property the field is bound to; a live binding sends each step at once.
    $model = $attributes->wire('model');
    $property = $model->value();
    throw_unless(preg_match('/^[A-Za-z_][A-Za-z0-9_.]*$/', $property) === 1, InvalidArgumentException::class, 'The stepper needs a wire:model.');
    $live = $model->hasModifier('live') ? 'true' : 'false';
    $current = 'parseInt($wire.'.$property.')';
    $min = (int) $min;
    $max = $max === null ? null : (int) $max;
    $number = is_numeric($value) ? (int) $value : null;

    $less = sprintf("\$wire.\$set('%s', Math.max(%d, (%s || %d) - 1), %s)", $property, $min, $current, $min + 1, $live);
    $step = sprintf('(%s || %d) + 1', $current, $min - 1);
    $more = sprintf("\$wire.\$set('%s', %s, %s)", $property, $max === null ? $step : sprintf('Math.min(%d, %s)', $max, $step), $live);

    $root = $attributes->only(['class', 'data-test', 'x-show']);
    $input = $attributes->except(['class', 'data-test', 'x-show']);
@endphp

<div {{ $root->class(['comelo-stepper', 'comelo-field', 'has-error' => filled($error)]) }}>
    <div class="comelo-stepper__row">
        <label for="{{ $id }}" class="comelo-field__label comelo-stepper__label">{{ $label }}</label>
        <div class="comelo-stepper__controls">
            <x-comelo.button
                class="comelo-stepper__step"
                aria-label="{{ __('One less: :label', ['label' => $label]) }}"
                :disabled="$number !== null && $number <= $min"
                x-bind:disabled="{{ $current }} <= {{ $min }}"
                x-on:click="{!! $less !!}"
            >−</x-comelo.button>
            <div class="comelo-field__well comelo-stepper__well">
                <input
                    type="number"
                    id="{{ $id }}"
                    name="{{ $name }}"
                    min="{{ $min }}"
                    @if ($max !== null) max="{{ $max }}" @endif
                    inputmode="numeric"
                    @if ($error) aria-invalid="true" @endif
                    @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
                    {{ $input->class(['comelo-field__input', 'comelo-stepper__input']) }}
                >
            </div>
            <x-comelo.button
                class="comelo-stepper__step"
                aria-label="{{ __('One more: :label', ['label' => $label]) }}"
                :disabled="$max !== null && $number !== null && $number >= $max"
                :x-bind:disabled="$max === null ? null : $current.' >= '.$max"
                x-on:click="{!! $more !!}"
            >+</x-comelo.button>
        </div>
    </div>
    @if ($hint)
        <p id="{{ $id }}-hint" class="comelo-field__hint">{{ $hint }}</p>
    @endif
    @if ($error)
        <p id="{{ $id }}-error" class="comelo-field__error">{{ $error }}</p>
    @endif
</div>
