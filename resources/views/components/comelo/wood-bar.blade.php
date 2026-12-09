@props([
    'title',
    'brand' => null,
    'search' => true,
    'searchName' => 'q',
    'searchValue' => null,
    'settingsHref' => null,
    'headingLevel' => 1,
])

@php
    $heading = 'h'.max(1, min(6, (int) $headingLevel));
    $searchBindings = ['wire:model', 'wire:model.live', 'wire:model.live.debounce.300ms', 'x-model'];
@endphp

<header {{ $attributes->except($searchBindings)->class(['comelo-bar', 'comelo-wood-dark', 'comelo-bar--switcher' => isset($switcher)]) }}>
    <div class="comelo-bar__start">
        <span class="comelo-bar__mark">
            <span class="comelo-bar__brand">{{ $brand ?? config('app.name') }}</span>
            <x-comelo.beta-badge />
        </span>
        @isset($switcher)
            {{ $switcher }}
        @endisset
    </div>
    <{{ $heading }} class="comelo-bar__title">{{ $title }}</{{ $heading }}>
    <div class="comelo-bar__end">
        @if ($search)
            <div class="comelo-bar__search" role="search">
                <label class="comelo-bar__field">
                    <svg class="comelo-bar__icon" viewBox="0 0 20 20" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="m12.6 12.6 4.4 4.4" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>
                    <span class="comelo-sr-only">{{ __('Search') }}</span>
                    <input type="search" name="{{ $searchName }}" value="{{ $searchValue }}" placeholder="{{ __('Search a product…') }}" autocomplete="off" {{ $attributes->only($searchBindings) }}>
                </label>
            </div>
        @endif
        @if ($settingsHref)
            <a href="{{ $settingsHref }}" class="comelo-bar__settings comelo-focus" aria-label="{{ __('Settings') }}" title="{{ __('Settings') }}">
                <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M10 6.6a3.4 3.4 0 1 0 0 6.8 3.4 3.4 0 0 0 0-6.8Zm7 4.6v-2.4l-2-.4a5.5 5.5 0 0 0-.6-1.4l1.2-1.7-1.7-1.7-1.7 1.2a5.5 5.5 0 0 0-1.4-.6L10.4 2H8l-.4 2a5.5 5.5 0 0 0-1.4.6L4.5 3.4 2.8 5.1 4 6.8a5.5 5.5 0 0 0-.6 1.4l-2 .4v2.4l2 .4c.1.5.3 1 .6 1.4l-1.2 1.7 1.7 1.7 1.7-1.2c.4.3.9.5 1.4.6l.4 2h2.4l.4-2c.5-.1 1-.3 1.4-.6l1.7 1.2 1.7-1.7-1.2-1.7c.3-.4.5-.9.6-1.4l2-.4Z" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/></svg>
            </a>
        @endif
    </div>
</header>
