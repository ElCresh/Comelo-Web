@props([
    'title',
    'headingLevel' => 2,
])

@php
    $heading = 'h'.max(1, min(6, (int) $headingLevel));
@endphp

<section {{ $attributes->class(['comelo-pad']) }}>
    <header class="comelo-pad__header">
        <{{ $heading }} class="comelo-pad__title">{{ $title }}</{{ $heading }}>
        @isset($header)
            <div class="comelo-pad__tools">{{ $header }}</div>
        @endisset
    </header>
    <div class="comelo-pad__body">
        {{ $slot }}
    </div>
    @isset($footer)
        <footer class="comelo-pad__footer">{{ $footer }}</footer>
    @endisset
</section>
