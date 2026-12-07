@props([
    'place',
    'active' => false,
])

@php
    $type = in_array($place->type, ['fridge', 'freezer', 'pantry', 'other'], true) ? $place->type : 'other';
    $material = ['freezer' => 'comelo-frost', 'pantry' => 'comelo-wood'][$type] ?? null;
@endphp

<a
    href="#place-{{ $place->id }}"
    {{ $attributes->class(['comelo-place-tab', 'comelo-focus', 'comelo-place--'.$type, $material, 'is-active' => $active]) }}
    data-place-type="{{ $type }}"
    @if ($active) aria-current="true" @endif
>{{ $place->name }}</a>
