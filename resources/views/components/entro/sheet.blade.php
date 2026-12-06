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
    <section {{ $attributes->class(['entro-sheet', 'entro-sheet--inline']) }} aria-labelledby="{{ $id }}-title">
        <header class="entro-sheet__header">
            <h2 id="{{ $id }}-title" class="entro-sheet__title">{{ $title }}</h2>
        </header>
        <div class="entro-sheet__body">{{ $slot }}</div>
    </section>
@else
    <div
        class="entro-sheet-layer"
        x-show="{{ $show }}"
        x-cloak
        x-transition.opacity.duration.150ms
        x-on:keydown.escape.window="if ({{ $show }} && $el === [...document.querySelectorAll('.entro-sheet-layer')].filter((layer) => layer.style.display !== 'none').pop()) { $event.preventDefault(); {{ $show }} = false }"
    >
        <div class="entro-sheet-barrier" x-on:click="{{ $show }} = false" aria-hidden="true"></div>
        <section
            {{ $attributes->class(['entro-sheet']) }}
            role="dialog"
            aria-modal="true"
            aria-labelledby="{{ $id }}-title"
            tabindex="-1"
            x-trap.inert.noscroll="{{ $show }}"
        >
            <div class="entro-sheet__handle" aria-hidden="true"></div>
            <header class="entro-sheet__header">
                <h2 id="{{ $id }}-title" class="entro-sheet__title">{{ $title }}</h2>
                <button type="button" class="entro-sheet__close entro-focus" x-on:click="{{ $show }} = false" aria-label="{{ __('Close') }}">
                    <svg viewBox="0 0 20 20" aria-hidden="true"><path d="m5.5 5.5 9 9m0-9-9 9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
            </header>
            <div class="entro-sheet__body">{{ $slot }}</div>
        </section>
    </div>
@endif
