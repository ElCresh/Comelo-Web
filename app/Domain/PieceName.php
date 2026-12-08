<?php

namespace App\Domain;

/**
 * The name of one piece of a multipack, by the resolved shape of the product: a jar of a
 * 4-jar package, a bottle of a 6-bottle one. Shapes without a better word say "piece".
 */
final class PieceName
{
    /**
     * The noun in the current language, in the form that agrees with $count.
     */
    public static function noun(string $shape, int $count): string
    {
        return match ($shape) {
            'jar' => trans_choice('jar|jars', $count),
            'bottle' => trans_choice('bottle|bottles', $count),
            'can' => trans_choice('can|cans', $count),
            default => trans_choice('piece|pieces', $count),
        };
    }

    /**
     * The plural noun, for a sentence about several pieces ("Split into jars").
     */
    public static function plural(string $shape): string
    {
        return self::noun($shape, 2);
    }

    /**
     * The count with its noun: "8 jars".
     */
    public static function amount(string $shape, int $count): string
    {
        return $count.' '.self::noun($shape, $count);
    }

    /**
     * "8 jars of 125 g", or "8 jars" when the quantity of a piece is not known.
     */
    public static function amountOf(string $shape, int $count, ?string $unitQuantity): string
    {
        $amount = self::amount($shape, $count);

        return $unitQuantity === null
            ? $amount
            : __(':amount of :quantity', ['amount' => $amount, 'quantity' => $unitQuantity]);
    }
}
