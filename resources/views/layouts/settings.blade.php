@php
    // Settings pages: back to the pantry, the section menu and one large sheet. $active names the open section;
    // without it (the settings index) a narrow screen shows the menu alone.
    $items = [
        ['account', __('Account'), route('settings.account')],
        ['security', __('Security'), route('settings.security')],
        ['devices', __('Devices'), route('settings.devices')],
        ['appearance', __('Appearance'), route('settings.appearance')],
        ['preferences', __('Preferences'), route('settings.preferences')],
        ['households', __('Households'), route('settings.households')],
    ];
    // The admin panel is outside the settings: its entry shows only to administrators.
    if (auth()->user()?->is_admin) {
        $items[] = ['administration', __('Administration'), url('/admin')];
    }
    $active ??= null;
    $wideCurrent ??= null;
    // A page below a section (one household) goes back to that section instead of the menu.
    $backTo ??= null;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@include('partials.appearance-class')>
    <head>
        @include('partials.head')
    </head>
    <body class="comelo-page">
        <x-comelo.settings-layout
            :title="$title ?? __('Settings')"
            :back-href="$backTo[0] ?? ($active ? route('settings') : url('/'))"
            :back-label="$backTo[1] ?? ($active ? __('Settings') : __('Pantry'))"
            :back-glyph="$active ? '‹' : '←'"
            :menu-only="$active === null"
        >
            <x-slot:menu>
                <x-comelo.settings-menu :items="$items" :active="$active" :wide-current="$wideCurrent" />
            </x-slot:menu>
            {{ $slot }}
        </x-comelo.settings-layout>
    </body>
</html>
