<?php

namespace App\Domain;

use Carbon\CarbonImmutable;

/**
 * Effective expiry of an item: the nearer of the printed expiry and the after-opening expiry.
 */
final class EffectiveExpiry
{
    /**
     * @return ?string Y-m-d date, or null when the item has no expiry
     */
    public static function of(?string $expiryDate, bool $monthOnly, ?string $openedOn, ?int $openedShelfLifeDays): ?string
    {
        $printed = null;
        if ($expiryDate !== null) {
            $date = CarbonImmutable::parse($expiryDate)->startOfDay();
            $printed = $monthOnly ? $date->endOfMonth()->startOfDay() : $date;
        }

        $afterOpening = null;
        if ($openedOn !== null && $openedShelfLifeDays !== null) {
            $afterOpening = CarbonImmutable::parse($openedOn)->startOfDay()->addDays($openedShelfLifeDays);
        }

        if ($printed === null || $afterOpening === null) {
            return ($printed ?? $afterOpening)?->toDateString();
        }

        return ($afterOpening < $printed ? $afterOpening : $printed)->toDateString();
    }
}
