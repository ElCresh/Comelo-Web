@props([
    'name',
    'expiryLabel' => null,
    'urgency' => null,
    'shape' => 'generic',
    'fill' => null,
    'uid',
    'href' => null,
])

@php
    use App\Support\PackageShapes;
    use App\Support\Urgency;

    $level = Urgency::fromValue($urgency);
    $shapeName = PackageShapes::name($shape);
    [$zoneX, $zoneY, $zoneW, $zoneH] = PackageShapes::labelZone($shapeName);
    $width = PackageShapes::WIDTH;
    $height = PackageShapes::HEIGHT;

    $percent = fn (float $value): string => rtrim(rtrim(number_format($value * 100, 3, '.', ''), '0'), '.').'%';

    // The label is centred on its zone; the flex spacers below keep it inside the package when it grows.
    $centre = ($zoneY + $zoneH / 2) / $height;
    $push = 2 * $centre - 1;
    $pushTop = $push > 0 ? 'calc('.$percent($push).' + '.round(6 * $centre, 2).'px)' : '0px';
    $pushBottom = $push < 0 ? 'calc('.$percent(-$push).' - '.round(6 * $centre, 2).'px)' : '0px';

    // A small, stable tilt per package: labels are stuck on by hand.
    $tilt = ((crc32((string) $uid) % 7) - 3) * 0.63;

    $style = implode('; ', [
        '--label-x: '.$percent(($zoneX + $zoneW / 2) / $width),
        '--label-w: '.$percent($zoneW / $width),
        '--label-push-top: '.$pushTop,
        '--label-push-bottom: '.$pushBottom,
        '--label-tilt: '.round($tilt, 2).'deg',
    ]);

    $due = $level->describe($expiryLabel);
    $tag = $href ? 'a' : 'button';
@endphp

<{{ $tag }}
    @if ($href) href="{{ $href }}" @else type="button" @endif
    {{ $attributes->class(['comelo-package', 'comelo-focus']) }}
    data-urgency="{{ $level->value }}"
    data-shape="{{ $shapeName }}"
    style="{{ $style }}"
>
    <span class="comelo-package__shape" aria-hidden="true">{!! PackageShapes::render($shapeName, $fill ?? 'comelo-color-package-'.$shapeName, (string) $uid) !!}</span>
    <span class="comelo-package__zone">
        <span class="comelo-package__push-top"></span>
        <span class="comelo-package__space"></span>
        <span class="comelo-package__label">
            <span class="comelo-package__name">{{ $name }}</span>
            @if ($due !== '')
                <span class="comelo-package__due">{{ $due }}</span>
            @endif
        </span>
        <span class="comelo-package__space"></span>
        <span class="comelo-package__push-bottom"></span>
    </span>
</{{ $tag }}>
