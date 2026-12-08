<?php

namespace App\Domain\OpenFoodFacts;

use App\Models\OffProduct;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Date;

/**
 * Product data for a normalized barcode, from the shared off_products cache or, on a miss,
 * from Open Food Facts. "Not found" is cached too and asked again after a day.
 */
class Lookup
{
    private const NOT_FOUND_DAYS = 1;

    public function __construct(private readonly Client $client) {}

    /**
     * @param  string  $barcode  EAN-13.
     *
     * @throws OpenFoodFactsUnavailable when the cache has nothing usable and Open Food Facts does not answer.
     */
    public function find(string $barcode): OffProduct
    {
        $cached = OffProduct::find($barcode);

        if ($cached !== null && ($cached->found || $cached->fetched_at->greaterThan(Date::now()->subDays(self::NOT_FOUND_DAYS)))) {
            return $cached;
        }

        try {
            $product = $this->client->product($barcode);
        } catch (OpenFoodFactsUnavailable $e) {
            // An expired "not found" is still the best answer there is.
            return $cached ?? throw $e;
        }

        // A row that was not found becomes found through the cache update, which keeps the history.
        if ($cached !== null && $product !== null) {
            (new OffCacheUpdate)->apply($cached, $product, 'reload');

            return $cached;
        }

        return OffProduct::updateOrCreate(['barcode' => $barcode], [
            'found' => $product !== null,
            'data' => $product,
            'fetched_at' => Date::now(),
        ]);
    }

    /**
     * The proposal for the product fields (Open Food Facts data with the corrections of the
     * administrators on top), with the texts cut to the length of the columns
     * they fill. The name is in [locale] (by default the one of the request), else in English,
     * else in the main language of the product.
     *
     * @return array{name: ?string, brand: ?string, quantity: ?string, shape: ?string, categories: list<string>}
     */
    public static function fields(OffProduct $product, ?string $locale = null): array
    {
        $data = OffCorrections::effectiveData($product);
        $categories = array_values(array_filter($data['categories_tags'] ?? [], is_string(...)));
        $shape = $product->found
            ? (array_key_exists('shape', $data) ? $data['shape'] : OffCorrections::derivedShape($data))
            : null;

        return [
            'name' => self::name($data, $locale ?? App::getLocale()),
            'brand' => self::text($data['brands'] ?? null, 100),
            'quantity' => self::text($data['quantity'] ?? null, 50),
            'shape' => $shape,
            'categories' => $categories,
        ];
    }

    /**
     * The name of the product in exactly this language, without falling back.
     */
    public static function ownName(OffProduct $product, string $locale): ?string
    {
        return self::text(OffCorrections::effectiveData($product)['product_name_'.$locale] ?? null, 150);
    }

    /**
     * The names the rule falls back to when a language has none: English, then the main one.
     *
     * @return list<string>
     */
    public static function fallbackNames(OffProduct $product): array
    {
        $data = OffCorrections::effectiveData($product);

        return array_values(array_filter(
            [self::text($data['product_name_en'] ?? null, 150), self::text($data['product_name'] ?? null, 150)],
            fn (?string $name): bool => $name !== null,
        ));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function name(array $data, string $locale): ?string
    {
        foreach (array_unique([$locale, 'en']) as $language) {
            $name = self::text($data['product_name_'.$language] ?? null, 150);
            if ($name !== null) {
                return $name;
            }
        }

        return self::text($data['product_name'] ?? null, 150);
    }

    private static function text(mixed $value, int $length): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return mb_substr(trim($value), 0, $length);
    }
}
