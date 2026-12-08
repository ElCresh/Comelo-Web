<?php

namespace App\Domain;

/**
 * The "N x Q" package quantity rule ("4 x 125 g"): the number of pieces in a package and the
 * quantity of each. Looks for `N <sep> Q [unit]` with <sep> one of x X × * (optional spaces),
 * 2 <= N <= 99, Q with `.` or `,` decimals and an optional unit not followed by any letter.
 * A match preceded by a separator, or whose Q is followed by another separator and a number
 * (chained "12 x 6 x 100 g"), is not a match. Identical repeated matches (unit compared
 * case-insensitively, first spelling kept) count once; two or more different matches are
 * ambiguous and give null. Cases: resources/contract/api/fixtures/package-quantities.json.
 */
final class PackageQuantity
{
    // The lookbehind for a preceding separator has a variable length: it is checked in code.
    private const PATTERN = '/(?<![0-9.,])([0-9]+)\s*[xX×*]\s*([0-9]+(?:[.,][0-9]+)?)(?:\s*(kg|mg|ml|cl|dl|lt|gr|g|l))?(?!\p{L})(?!\s*[xX×*]\s*[0-9])/iu';

    private const SEPARATOR_BEFORE = '/[xX×*]\s*$/u';

    public static function units(?string $text): ?int
    {
        return self::read($text)['units'] ?? null;
    }

    public static function unitQuantity(?string $text): ?string
    {
        return self::read($text)['unit_quantity'] ?? null;
    }

    /**
     * @return array{units: int, unit_quantity: string}|null
     */
    private static function read(?string $text): ?array
    {
        if ($text === null || $text === '') {
            return null;
        }

        $found = [];
        $offset = 0;
        $length = strlen($text);

        while ($offset <= $length) {
            $result = preg_match(self::PATTERN, $text, $m, PREG_OFFSET_CAPTURE, $offset);
            if ($result === false) {
                // Not valid UTF-8 (or too complex): not recognised, never an error for the caller.
                return null;
            }
            if ($result === 0) {
                break;
            }

            $start = $m[0][1];

            if (preg_match(self::SEPARATOR_BEFORE, substr($text, 0, $start)) === 1) {
                // Not a match at this position; the next one may start inside this text.
                $offset = $start + 1;
                // Never resume inside a multibyte character.
                while ($offset < $length && (ord($text[$offset]) & 0xC0) === 0x80) {
                    $offset++;
                }

                continue;
            }

            $offset = $start + max(1, strlen($m[0][0]));

            $units = (int) $m[1][0];
            if ($units < 2 || $units > 99) {
                continue;
            }

            $unit = $m[3][0] ?? '';
            $unitQuantity = $unit !== '' ? $m[2][0].' '.$unit : $m[2][0];
            $key = $units.'|'.mb_strtolower($unitQuantity);
            $found[$key] ??= ['units' => $units, 'unit_quantity' => $unitQuantity];
        }

        return count($found) === 1 ? reset($found) : null;
    }
}
