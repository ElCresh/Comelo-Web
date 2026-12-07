<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@include('partials.appearance-class')>
    <head>
        @include('partials.head')
    </head>
    <body class="comelo-page">
        <x-comelo.shelf-card :label="$title ?? null" :wide="$wide ?? false">
            {{ $slot }}
            <p class="comelo-door__source">
                <a href="{{ config('comelo.source_url') }}" class="comelo-door__link comelo-focus" target="_blank" rel="noopener">{{ __('Source code') }}</a>
                <span aria-hidden="true">·</span>
                <a href="{{ route('privacy') }}" class="comelo-door__link comelo-focus">{{ __('Privacy') }}</a>
            </p>
        </x-comelo.shelf-card>
    </body>
</html>
