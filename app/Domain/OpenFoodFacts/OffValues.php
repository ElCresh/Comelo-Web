<?php

namespace App\Domain\OpenFoodFacts;

use App\Domain\PackageQuantity;
use App\Models\OffProduct;
use App\Models\Product;

/**
 * The values a catalog product received from Open Food Facts, kept in products.off_values:
 * `locale` (the language the name was chosen in) and one key for each catalog field that is
 * still the effective Open Food Facts value. A key present means the field still comes from
 * Open Food Facts; a missing key means the person owns it.
 */
final class OffValues
{
    /**
     * @var list<string>
     */
    public const CATALOG_FIELDS = ['name', 'brand', 'package_description', 'units_per_package'];

    /**
     * What to store in off_values: the fields of the product equal to the effective values of
     * the Open Food Facts product (null equals null). The name is tried in each language in
     * order and the first one that reproduces it becomes `locale`; with none, the name is not
     * remembered and `locale` is the first language.
     *
     * @param  list<string>  $locales  Languages to try for the name, in order.
     * @return ?array<string, mixed> Null when the Open Food Facts product is not found.
     */
    public static function remember(Product $product, OffProduct $off, array $locales): ?array
    {
        if (! $off->found) {
            return null;
        }

        $locales = array_values(array_unique($locales));
        $locale = $locales[0];
        $values = ['locale' => $locale];

        foreach ($locales as $candidate) {
            if (Lookup::fields($off, $candidate)['name'] === $product->name) {
                $locale = $candidate;
                $values = ['locale' => $locale, 'name' => $product->name];
                break;
            }
        }

        $fields = Lookup::fields($off, $locale);

        if ($product->brand === $fields['brand']) {
            $values['brand'] = $product->brand;
        }

        if ($product->package_description === $fields['quantity']) {
            $values['package_description'] = $product->package_description;
        }

        $units = PackageQuantity::units($fields['quantity']);
        if ($product->units_per_package === $units) {
            $values['units_per_package'] = $units;
        }

        return $values;
    }

    /**
     * Whether the field is still the one received from Open Food Facts: remembered and equal
     * to the remembered value. A product without remembered values has no such field.
     */
    public static function isUntouched(Product $product, string $field): bool
    {
        $remembered = $product->off_values;

        return is_array($remembered)
            && in_array($field, self::CATALOG_FIELDS, true)
            && array_key_exists($field, $remembered)
            && $product->{$field} === $remembered[$field];
    }
}
