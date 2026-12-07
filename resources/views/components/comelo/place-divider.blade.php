@props([
    'place',
    'count' => null,
    'headingLevel' => 3,
])

@php
    $type = in_array($place->type, ['fridge', 'freezer', 'pantry', 'other'], true) ? $place->type : 'other';
    $material = ['freezer' => 'comelo-frost', 'pantry' => 'comelo-wood'][$type] ?? null;
    $heading = 'h'.max(1, min(6, (int) $headingLevel));
@endphp

<div {{ $attributes->class(['comelo-place-divider']) }} id="place-{{ $place->id }}" data-place-type="{{ $type }}">
    <{{ $heading }} @class(['comelo-place-divider__strip', 'comelo-place--'.$type, $material])>
        <span class="comelo-place-divider__name">{{ $place->name }}</span>
        @if ($count !== null)
            <span class="comelo-place-divider__count" aria-hidden="true">{{ $count }}</span>
            <span class="comelo-sr-only">{{ trans_choice(':count item|:count items', (int) $count) }}</span>
        @endif
    </{{ $heading }}>
</div>
