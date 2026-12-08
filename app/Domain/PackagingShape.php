<?php

namespace App\Domain;

use App\Domain\Contract\Contract;

/**
 * Product shape rule: the user's choice, else the shape derived from Open Food Facts data,
 * else "generic".
 */
final class PackagingShape
{
    /**
     * Every shape the contract allows.
     *
     * @var list<string>
     */
    public const SHAPES = ['jar', 'bottle', 'can', 'box', 'carton', 'bag', 'tray', 'egg-carton', 'generic'];

    /**
     * Names of the shapes for people, in the order of SHAPES.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'jar' => __('Jar'),
            'bottle' => __('Bottle'),
            'can' => __('Can'),
            'box' => __('Box'),
            'carton' => __('Carton'),
            'bag' => __('Bag'),
            'tray' => __('Tray'),
            'egg-carton' => __('Egg carton'),
            'generic' => __('Other'),
        ];
    }

    /**
     * Name of a shape for people; an unknown value is shown as it is.
     */
    public static function label(?string $shape): ?string
    {
        return $shape === null ? null : (self::labels()[$shape] ?? $shape);
    }

    /**
     * @var array{packaging_shapes: array<string, string>, categories: array<string, string>}|null
     */
    private static ?array $map = null;

    /**
     * @return array{packaging_shapes: array<string, string>, categories: array<string, string>}
     */
    private static function map(): array
    {
        return self::$map ??= json_decode(
            file_get_contents(Contract::path('data/packaging-shapes.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    /**
     * First mapped packaging shape, then categories from the most to the least specific.
     *
     * @param  list<string>  $packagingShapes
     * @param  list<string>  $categoriesTags
     */
    public static function fromOpenFoodFacts(array $packagingShapes, array $categoriesTags): ?string
    {
        $map = self::map();
        foreach ($packagingShapes as $tag) {
            if (isset($map['packaging_shapes'][$tag])) {
                return $map['packaging_shapes'][$tag];
            }
        }
        foreach (array_reverse($categoriesTags) as $tag) {
            if (isset($map['categories'][$tag])) {
                return $map['categories'][$tag];
            }
        }

        return null;
    }

    public static function resolve(?string $shape, ?string $offShape): string
    {
        return $shape ?? $offShape ?? 'generic';
    }
}
