<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@include('partials.appearance-class')>
    <head>
        @include('partials.head')
    </head>
    <body class="comelo-page">
        <x-comelo.shelf-card :label="$title ?? null">
            {{ $slot }}
            <p class="comelo-door__source"><a href="{{ config('comelo.source_url') }}" class="comelo-door__link comelo-focus" target="_blank" rel="noopener">{{ __('Source code') }}</a></p>
        </x-comelo.shelf-card>
    </body>
</html>
