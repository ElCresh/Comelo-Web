@props([
    'label' => null,
])

@php
    use App\Support\PackageShapes;

    // Decorative stock for the shelves: shapes only, no text, blurred by the stylesheet.
    $rows = [
        ['jar', 'bottle', 'box', 'can', 'carton', 'bag', 'jar'],
        ['egg-carton', 'can', 'tray', 'bottle', 'box', 'jar', 'carton'],
    ];
    $key = 'door-'.substr(md5((string) spl_object_id($attributes).microtime()), 0, 6);
@endphp

<div {{ $attributes->class(['entro-door', 'entro-wall', 'entro-wall--lit']) }}>
    <div class="entro-door__shelves" aria-hidden="true">
        @foreach ($rows as $r => $shapes)
            <div class="entro-door__shelf">
                <div class="entro-door__stock">
                    @foreach ($shapes as $i => $shape)
                        <span class="entro-door__package">{!! PackageShapes::render($shape, 'entro-color-package-'.$shape, $key.'-'.$r.'-'.$i) !!}</span>
                    @endforeach
                </div>
                <div class="entro-shelf__plank">
                    <div class="entro-shelf__top entro-wood"></div>
                    <div class="entro-shelf__front entro-wood"></div>
                </div>
            </div>
        @endforeach
    </div>

    <section class="entro-door__card" @if ($label) aria-label="{{ $label }}" @endif>
        <span class="entro-door__pin" aria-hidden="true"></span>
        <div class="entro-door__form">{{ $slot }}</div>
    </section>
</div>
