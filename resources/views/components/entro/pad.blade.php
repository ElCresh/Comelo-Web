@props([
    'title',
    'headingLevel' => 2,
])

@php
    $heading = 'h'.max(1, min(6, (int) $headingLevel));
@endphp

<section {{ $attributes->class(['entro-pad']) }}>
    <header class="entro-pad__header">
        <{{ $heading }} class="entro-pad__title">{{ $title }}</{{ $heading }}>
        @isset($header)
            <div class="entro-pad__tools">{{ $header }}</div>
        @endisset
    </header>
    <div class="entro-pad__body">
        {{ $slot }}
    </div>
    @isset($footer)
        <footer class="entro-pad__footer">{{ $footer }}</footer>
    @endisset
</section>
