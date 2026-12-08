<?php

namespace App\Domain\OpenFoodFacts;

use App\Domain\PackageQuantity;
use App\Models\OffProduct;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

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
     * the Open Food Facts product (null equals null), or to the raw values of Open Food Facts
     * without the corrections, which a product received before an administrator corrected
     * them. The value remembered is the one the product holds, so a raw one is brought to the
     * effective value by the next propagation. The name is first looked for in each language in
     * order, and the first language that has exactly it becomes `locale`; otherwise, when it is
     * the English or main name the rule falls back to, it is remembered with the first language
     * (which had no name at the completion, and the next propagation brings its name); with none, the name is not remembered
     * and `locale` is the first language. The units are remembered only with the package
     * description they were derived from.
     *
     * @param  list<string>  $locales  Languages to try for the name, in order.
     * @return ?array<string, mixed> Null when the Open Food Facts product is not found.
     */
    public static function remember(Product $product, OffProduct $off, array $locales): ?array
    {
        if (! $off->found) {
            return null;
        }

        $raw = $off->replicate();
        $raw->overrides = null;
        $sources = [$off, $raw];

        $locales = array_values(array_unique($locales));
        $locale = $locales[0];
        $values = ['locale' => $locale];

        foreach ($locales as $candidate) {
            foreach ($sources as $source) {
                if (Lookup::ownName($source, $candidate) === $product->name) {
                    $locale = $candidate;
                    $values = ['locale' => $locale, 'name' => $product->name];
                    break 2;
                }
            }
        }

        // Otherwise a name it falls back to (English, the main one) was received while the first
        // language had none: it belongs to that language, which may have a name now.
        if (! array_key_exists('name', $values)) {
            foreach ($sources as $source) {
                if (in_array($product->name, Lookup::fallbackNames($source), true)) {
                    $values['name'] = $product->name;
                    break;
                }
            }
        }

        $fields = array_map(fn (OffProduct $source): array => Lookup::fields($source, $locale), $sources);

        if (in_array($product->brand, array_column($fields, 'brand'), true)) {
            $values['brand'] = $product->brand;
        }

        foreach ($fields as $candidate) {
            if ($product->package_description === $candidate['quantity']) {
                $values['package_description'] = $product->package_description;

                if ($product->units_per_package === PackageQuantity::units($candidate['quantity'])) {
                    $values['units_per_package'] = $product->units_per_package;
                }
                break;
            }
        }

        return $values;
    }

    /**
     * The languages a name of the household was completed in: those of its members, the owner's
     * first, then by the time they joined. Other languages are not tried, so an English name
     * in a household that reads only Italian counts as the fallback of the Italian one.
     *
     * @return list<string>
     */
    public static function householdLocales(string $householdId): array
    {
        return DB::table('household_members')
            ->join('users', 'users.id', '=', 'household_members.user_id')
            ->where('household_members.household_id', $householdId)
            ->orderByRaw("case when household_members.role = 'owner' then 0 else 1 end")
            ->orderBy('household_members.joined_at')
            ->pluck('users.locale')
            ->filter(fn (mixed $locale): bool => is_string($locale) && $locale !== '')
            ->unique()
            ->values()
            ->all();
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
