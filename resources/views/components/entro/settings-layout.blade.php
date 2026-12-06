@props([
    'title',
    'backHref',
    'backLabel',
    'backGlyph' => '←',
    'menuOnly' => false,
])

{{-- menuOnly: on a narrow screen only the menu is shown (the settings index); otherwise only the sheet. Wide screens show both. --}}
<div {{ $attributes->class(['entro-settings', 'entro-settings--index' => $menuOnly]) }}>
    <header class="entro-bar entro-settings__bar entro-wood-dark">
        <a href="{{ $backHref }}" class="entro-bar__brand entro-settings__back entro-focus">
            <span aria-hidden="true">{{ $backGlyph }}</span> {{ $backLabel }}
        </a>
        <h1 class="entro-bar__title">{{ $title }}</h1>
    </header>

    <x-entro.wall class="entro-settings__wall">
        <div class="entro-settings__grid">
            @isset($menu)
                <div class="entro-settings__menu">{{ $menu }}</div>
            @endisset
            <section class="entro-sheet entro-sheet--inline entro-settings__sheet" aria-label="{{ $title }}">
                <div class="entro-sheet__body">{{ $slot }}</div>
            </section>
        </div>
    </x-entro.wall>
</div>
