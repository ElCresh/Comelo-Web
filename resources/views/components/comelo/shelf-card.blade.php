@props([
    'label' => null,
    'wide' => false,
    'uid' => 'door',
])

@php
    use App\Support\PackageShapes;

    // Decorative stock for the shelves: shapes only, no text, blurred by the stylesheet.
    $rows = [
        ['jar', 'bottle', 'box', 'can', 'carton', 'bag', 'jar'],
        ['egg-carton', 'can', 'tray', 'bottle', 'box', 'jar', 'carton'],
    ];
    $key = 'door-'.substr(md5((string) $uid), 0, 6);
@endphp

<div {{ $attributes->class(['comelo-door', 'comelo-door--wide' => $wide, 'comelo-wall', 'comelo-wall--lit']) }}>
    <div class="comelo-door__shelves" aria-hidden="true">
        @foreach ($rows as $r => $shapes)
            <div class="comelo-door__shelf">
                <div class="comelo-door__stock">
                    @foreach ($shapes as $i => $shape)
                        <span class="comelo-door__package">{!! PackageShapes::render($shape, 'comelo-color-package-'.$shape, $key.'-'.$r.'-'.$i) !!}</span>
                    @endforeach
                </div>
                <div class="comelo-shelf__plank">
                    <div class="comelo-shelf__top comelo-wood"></div>
                    <div class="comelo-shelf__front comelo-wood"></div>
                </div>
            </div>
        @endforeach
    </div>

    <section class="comelo-door__card" @if ($label) aria-label="{{ $label }}" @endif>
        <span class="comelo-door__pin" aria-hidden="true"></span>
        <p class="comelo-door__brand">
            <span class="comelo-door__wordmark">{{ config('app.name') }}</span>
            <x-comelo.beta-badge />
        </p>
        <div class="comelo-door__form">{{ $slot }}</div>
    </section>
</div>
