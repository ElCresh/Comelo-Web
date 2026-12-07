<?php

namespace App\Support;

use App\Domain\Contract\Contract;

/**
 * Inline SVG packaging shapes from the shared package.
 *
 * Every id inside a shape is prefixed with a caller-supplied unique key so that several
 * packages of the same shape can live in one document without clashing gradients.
 */
class PackageShapes
{
    /**
     * @var array<string, string>
     */
    private static array $cache = [];

    /**
     * @var array<string, array{0: float, 1: float, 2: float, 3: float}>|null
     */
    private static ?array $labelZones = null;

    /**
     * Width and height of the drawing every shape is made on.
     */
    public const WIDTH = 64;

    public const HEIGHT = 80;

    /**
     * @param  string  $shape  shape name; unknown names fall back to "generic"
     * @param  string|null  $fill  "#rrggbb" or a token name such as "comelo-color-cream"; anything else keeps the base colour
     * @param  string  $uid  key that makes the ids of this instance unique in the page
     */
    public static function render(string $shape, ?string $fill, string $uid): string
    {
        $svg = self::source($shape);
        $prefix = preg_replace('/[^A-Za-z0-9_-]/', '', $uid) ?? '';
        $prefix = $prefix === '' ? 's' : $prefix;

        $svg = preg_replace('/\bid="([^"]*)"/', 'id="'.$prefix.'-$1"', $svg) ?? $svg;
        $svg = preg_replace('/url\(#([^)]+)\)/', 'url(#'.$prefix.'-$1)', $svg) ?? $svg;
        $svg = preg_replace('/\bhref="#([^"]+)"/', 'href="#'.$prefix.'-$1"', $svg) ?? $svg;

        $color = self::color($fill);

        if ($color !== null) {
            $svg = preg_replace('/<svg\b/', '<svg style="--comelo-fill: '.$color.'; color: var(--comelo-fill)"', $svg, 1) ?? $svg;
        }

        return $svg;
    }

    /**
     * Name of the shape actually drawn for a requested shape.
     */
    public static function name(string $shape): string
    {
        return array_key_exists($shape, self::labelZones()) ? $shape : 'generic';
    }

    /**
     * Area of the drawing where the paper label goes: x, y, width, height on the 64 x 80 drawing.
     *
     * @return array{0: float, 1: float, 2: float, 3: float}
     */
    public static function labelZone(string $shape): array
    {
        return self::labelZones()[self::name($shape)];
    }

    /**
     * @return array<string, array{0: float, 1: float, 2: float, 3: float}>
     */
    private static function labelZones(): array
    {
        if (self::$labelZones === null) {
            $tokens = json_decode((string) file_get_contents(Contract::path('tokens/tokens.json')), true, flags: JSON_THROW_ON_ERROR);
            self::$labelZones = [];

            foreach ($tokens['shapes'] as $name => $shape) {
                self::$labelZones[$name] = array_map(floatval(...), array_values($shape['label']));
            }
        }

        return self::$labelZones;
    }

    private static function source(string $shape): string
    {
        $name = preg_match('/^[a-z0-9-]+$/', $shape) === 1 ? $shape : 'generic';

        try {
            $path = Contract::path("assets/shapes/{$name}.svg");
        } catch (\RuntimeException) {
            $name = 'generic';
            $path = Contract::path('assets/shapes/generic.svg');
        }

        return self::$cache[$name] ??= trim((string) file_get_contents($path));
    }

    private static function color(?string $fill): ?string
    {
        if ($fill === null) {
            return null;
        }

        if (preg_match('/^#[0-9a-fA-F]{6}$/', $fill) === 1) {
            return $fill;
        }

        if (preg_match('/^comelo-[a-z0-9-]+$/', $fill) === 1) {
            return "var(--{$fill})";
        }

        return null;
    }
}
