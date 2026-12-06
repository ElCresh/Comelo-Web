@php
    // Settings pages: back to the pantry, the section menu and one large sheet. $active names the open section;
    // without it (the settings index) a narrow screen shows the menu alone.
    $items = [
        ['account', __('Account'), route('settings.account')],
        ['security', __('Security'), route('settings.security')],
        ['appearance', __('Appearance'), route('settings.appearance')],
        ['preferences', __('Preferences'), route('settings.preferences')],
        ['households', __('Households'), url('/settings/households')],
    ];
    $active ??= null;
    $wideCurrent ??= null;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@include('partials.appearance-class')>
    <head>
        @include('partials.head')
    </head>
    <body class="entro-page">
        <x-entro.settings-layout
            :title="$title ?? __('Settings')"
            :back-href="$active ? route('settings') : url('/')"
            :back-label="$active ? __('Settings') : __('Pantry')"
            :back-glyph="$active ? '‹' : '←'"
            :menu-only="$active === null"
        >
            <x-slot:menu>
                <x-entro.settings-menu :items="$items" :active="$active" :wide-current="$wideCurrent" />
            </x-slot:menu>
            {{ $slot }}
        </x-entro.settings-layout>
    </body>
</html>
