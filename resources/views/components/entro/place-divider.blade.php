@props([
    'place',
    'count' => null,
    'headingLevel' => 3,
])

@php
    $type = in_array($place->type, ['fridge', 'freezer', 'pantry', 'other'], true) ? $place->type : 'other';
    $material = ['freezer' => 'entro-frost', 'pantry' => 'entro-wood'][$type] ?? null;
    $heading = 'h'.max(1, min(6, (int) $headingLevel));
@endphp

<div {{ $attributes->class(['entro-place-divider']) }} id="place-{{ $place->id }}" data-place-type="{{ $type }}">
    <{{ $heading }} @class(['entro-place-divider__strip', 'entro-place--'.$type, $material])>
        <span class="entro-place-divider__name">{{ $place->name }}</span>
        @if ($count !== null)
            <span class="entro-place-divider__count" aria-hidden="true">{{ $count }}</span>
            <span class="entro-sr-only">{{ trans_choice(':count item|:count items', (int) $count) }}</span>
        @endif
    </{{ $heading }}>
</div>
