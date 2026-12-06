<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@include('partials.appearance-class')>
    <head>
        @include('partials.head')
    </head>
    <body class="entro-page">
        <x-entro.shelf-card :label="$title ?? null">
            {{ $slot }}
            <p class="entro-door__source"><a href="{{ config('entro.source_url') }}" class="entro-door__link entro-focus" target="_blank" rel="noopener">{{ __('Source code') }}</a></p>
        </x-entro.shelf-card>
    </body>
</html>
