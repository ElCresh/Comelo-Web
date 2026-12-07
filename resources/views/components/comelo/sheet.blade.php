@props([
    'title',
    'show' => 'open',
    'inline' => false,
    'id' => null,
])

@php
    $id ??= 'sheet-'.substr(md5($title.spl_object_id($attributes)), 0, 8);
@endphp

@if ($inline)
    <section {{ $attributes->class(['comelo-sheet', 'comelo-sheet--inline']) }} aria-labelledby="{{ $id }}-title">
        <header class="comelo-sheet__header">
            <h2 id="{{ $id }}-title" class="comelo-sheet__title">{{ $title }}</h2>
        </header>
        <div class="comelo-sheet__body">{{ $slot }}</div>
    </section>
@else
    <div
        class="comelo-sheet-layer"
        x-show="{{ $show }}"
        x-cloak
        x-transition.opacity.duration.150ms
        x-on:keydown.escape.window="if ({{ $show }} && $el === [...document.querySelectorAll('.comelo-sheet-layer')].filter((layer) => layer.style.display !== 'none').pop()) { $event.preventDefault(); {{ $show }} = false }"
    >
        <div class="comelo-sheet-barrier" x-on:click="{{ $show }} = false" aria-hidden="true"></div>
        <section
            {{ $attributes->class(['comelo-sheet']) }}
            role="dialog"
            aria-modal="true"
            aria-labelledby="{{ $id }}-title"
            tabindex="-1"
            x-trap.inert.noscroll="{{ $show }}"
        >
            <div class="comelo-sheet__handle" aria-hidden="true"></div>
            <header class="comelo-sheet__header">
                <h2 id="{{ $id }}-title" class="comelo-sheet__title">{{ $title }}</h2>
                <button type="button" class="comelo-sheet__close comelo-focus" x-on:click="{{ $show }} = false" aria-label="{{ __('Close') }}">
                    <svg viewBox="0 0 20 20" aria-hidden="true"><path d="m5.5 5.5 9 9m0-9-9 9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
            </header>
            <div class="comelo-sheet__body">{{ $slot }}</div>
        </section>
    </div>
@endif
