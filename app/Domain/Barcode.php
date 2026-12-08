<?php

namespace App\Domain;

/**
 * Barcode rules: EAN-8, UPC-A and EAN-13 are normalized to 13 digits. EAN-8 codes are never
 * restricted (store brands use them); 12 and 13 digit restricted-circulation codes (in-store,
 * variable-weight) are never product barcodes.
 */
final class Barcode
{
    /**
     * @return array{normalized: ?string, restricted: bool}
     */
    public static function classify(string $code): array
    {
        $length = strlen($code);
        if (preg_match('/^\d+$/D', $code) !== 1 || ! in_array($length, [8, 12, 13], true)) {
            return ['normalized' => null, 'restricted' => false];
        }

        $normalized = str_pad($code, 13, '0', STR_PAD_LEFT);
        $restricted = false;
        if ($length !== 8) {
            $prefix = (int) substr($normalized, 0, 2);
            $restricted = $prefix === 2 || $prefix === 4 || ($prefix >= 20 && $prefix <= 29);
        }

        return ['normalized' => $normalized, 'restricted' => $restricted];
    }

    /**
     * The normalized barcode to store on a product, or null when invalid or restricted.
     */
    public static function forProduct(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        $result = self::classify($code);

        return $result['restricted'] ? null : $result['normalized'];
    }
}
