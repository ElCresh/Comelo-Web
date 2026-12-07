@props([
    'title',
    'backHref',
    'backLabel',
    'backGlyph' => '←',
    'menuOnly' => false,
])

{{-- menuOnly: on a narrow screen only the menu is shown (the settings index); otherwise only the sheet. Wide screens show both. --}}
<div {{ $attributes->class(['comelo-settings', 'comelo-settings--index' => $menuOnly]) }}>
    <header class="comelo-bar comelo-settings__bar comelo-wood-dark">
        <a href="{{ $backHref }}" class="comelo-bar__brand comelo-settings__back comelo-focus">
            <span aria-hidden="true">{{ $backGlyph }}</span> {{ $backLabel }}
        </a>
        <h1 class="comelo-bar__title">{{ $title }}</h1>
    </header>

    <x-comelo.wall class="comelo-settings__wall">
        <div class="comelo-settings__grid">
            @isset($menu)
                <div class="comelo-settings__menu">{{ $menu }}</div>
            @endisset
            <section class="comelo-sheet comelo-sheet--inline comelo-settings__sheet" aria-label="{{ $title }}">
                <div class="comelo-sheet__body">{{ $slot }}</div>
            </section>
        </div>
    </x-comelo.wall>
</div>
