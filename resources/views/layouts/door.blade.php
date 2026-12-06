<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@include('partials.appearance-class')>
    <head>
        @include('partials.head')
    </head>
    <body class="entro-page">
        <x-entro.shelf-card :label="$title ?? null">
            {{ $slot }}
        </x-entro.shelf-card>
    </body>
</html>
