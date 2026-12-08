<?php

namespace App\Filament;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;

/**
 * The label of a filter pill with its count beside it, as "Found 1,247".
 */
class CountedLabel
{
    public static function make(string $label, int $count): HtmlString
    {
        return new HtmlString(e($label).' <small class="admin-count">'.e(self::number($count)).'</small>');
    }

    public static function number(int $count): string
    {
        return (string) Number::format($count, locale: app()->getLocale());
    }
}
