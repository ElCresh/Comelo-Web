@props([
    'place',
    'active' => false,
])

@php
    $type = in_array($place->type, ['fridge', 'freezer', 'pantry', 'other'], true) ? $place->type : 'other';
    $material = ['freezer' => 'entro-frost', 'pantry' => 'entro-wood'][$type] ?? null;
@endphp

<a
    href="#place-{{ $place->id }}"
    {{ $attributes->class(['entro-place-tab', 'entro-focus', 'entro-place--'.$type, $material, 'is-active' => $active]) }}
    data-place-type="{{ $type }}"
    @if ($active) aria-current="true" @endif
>{{ $place->name }}</a>
