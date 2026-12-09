<?php

namespace App\Domain\Pantry;

use App\Domain\Barcode;
use App\Domain\OpenFoodFacts\Client;
use App\Domain\OpenFoodFacts\Lookup;
use App\Domain\OpenFoodFacts\OpenFoodFactsUnavailable;
use App\Domain\PackagingShape;
use App\Models\Household;
use App\Models\Item;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The single search field of "Add product": the household's catalogue first, then the product
 * of a typed barcode (Lookup, with its cache and instance limit, plus a limit per person), then
 * Open Food Facts by name. Open Food Facts never makes the search fail: without it only the
 * catalogue is shown.
 *
 * Only the catalogue is searched while typing (catalogue()); Open Food Facts, which asks not to be
 * used for search-as-you-type, is asked only when the person asks for it (find()).
 */
class ProductSearch
{
    private const CATALOG_RESULTS = 10;

    /**
     * Shortest text searched on Open Food Facts by name.
     */
    public const OFF_MIN_LENGTH = 3;

    public function __construct(
        private readonly Lookup $lookup,
        private readonly Client $client,
    ) {}

    /**
     * The catalogue only, with no request to Open Food Facts: what is shown while typing. The
     * household must be one the person can see (HouseholdFor).
     */
    public function catalogue(Household $household, string $text): ProductSearchResult
    {
        $text = self::clean($text);

        if ($text === '') {
            return new ProductSearchResult;
        }

        $code = Barcode::classify($text);
        $typedBarcode = $code['restricted'] ? null : $code['normalized'];

        return new ProductSearchResult(
            $this->catalog($household, $text, $typedBarcode),
            $typedBarcode,
            barcodeProblem: $code['restricted'] ? 'restricted' : null,
        );
    }

    /**
     * The catalogue, then Open Food Facts: the product of a typed barcode, or the products whose
     * name matches. Only on an explicit request of the person.
     */
    public function find(Household $household, User $user, string $text): ProductSearchResult
    {
        $text = self::clean($text);
        $local = $this->catalogue($household, $text);

        if ($text === '') {
            return $local;
        }

        $catalog = $local->catalog;
        $typedBarcode = $local->typedBarcode;
        $barcode = null;
        $barcodeProblem = $local->barcodeProblem;
        $queried = false;

        if ($typedBarcode !== null && ! in_array($typedBarcode, array_column($catalog, 'barcode'), true)) {
            [$barcode, $barcodeProblem] = $this->lookUp($user, $typedBarcode);
            $queried = true;
        }

        $off = [];
        $offUnavailable = false;

        // Digits are a code being typed, not a name.
        if (mb_strlen($text) >= self::OFF_MIN_LENGTH && preg_match('/^\d+$/', $text) !== 1) {
            $queried = true;

            try {
                $known = array_filter(array_column($catalog, 'barcode'));
                $off = array_values(array_filter(
                    $this->client->search($text, App::getLocale()),
                    fn (array $product): bool => ! in_array($product['barcode'], $known, true),
                ));
            } catch (OpenFoodFactsUnavailable) {
                $offUnavailable = true;
            }
        }

        return new ProductSearchResult($catalog, $typedBarcode, $barcode, $barcodeProblem, $off, $offUnavailable, external: $queried);
    }

    private static function clean(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Products of the household whose name or brand contains the text (or with the typed
     * barcode), each with the place of its most recent package, else the first place.
     *
     * @return list<array{product_id: string, name: string, brand: ?string, quantity: ?string, shape: string, units_per_package: ?int, barcode: ?string, place_id: ?string}>
     */
    private function catalog(Household $household, string $text, ?string $barcode): array
    {
        $like = '%'.mb_strtolower(str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text)).'%';

        // SQLite's own lower() leaves accented capitals alone: it has a Unicode one
        // (AppServiceProvider); MySQL and PostgreSQL fold Unicode in lower().
        $lower = DB::connection()->getDriverName() === 'sqlite' ? 'lower_unicode' : 'lower';

        $products = Product::where('household_id', $household->getKey())
            ->where(function ($query) use ($like, $barcode, $lower): void {
                $query->whereRaw("{$lower}(name) like ? escape '!'", [$like])
                    ->orWhereRaw("{$lower}(brand) like ? escape '!'", [$like]);

                if ($barcode !== null) {
                    $query->orWhere('barcode', $barcode);
                }
            })
            ->orderBy('name')
            ->orderBy('id')
            ->limit(self::CATALOG_RESULTS)
            ->get();

        if ($products->isEmpty()) {
            return [];
        }

        $firstPlace = $household->places()->orderBy('position')->orderBy('name')->orderBy('id')->value('id');

        // Most recent package first (open or closed), in places that still exist.
        $latestPlaces = [];
        $items = Item::where('household_id', $household->getKey())
            ->whereIn('product_id', $products->modelKeys())
            ->whereHas('place')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['product_id', 'place_id']);

        foreach ($items as $item) {
            $latestPlaces[$item->product_id] ??= $item->place_id;
        }

        return $products->map(fn (Product $product): array => [
            'product_id' => $product->getKey(),
            'name' => $product->name ?? $product->barcode ?? '',
            'brand' => $product->brand,
            'quantity' => $product->package_description,
            'shape' => PackagingShape::resolve($product->shape, $product->off_shape),
            'units_per_package' => $product->units_per_package,
            'barcode' => $product->barcode,
            'place_id' => $latestPlaces[$product->getKey()] ?? $firstPlace,
        ])->all();
    }

    /**
     * The Open Food Facts product of a typed barcode, within the person's limit.
     *
     * @return array{0: array{barcode: string, name: ?string, brand: ?string, quantity: ?string, shape: ?string}|null, 1: ?string}
     */
    private function lookUp(User $user, string $barcode): array
    {
        $limit = RateLimiter::limiter('web-barcodes')($user);
        $key = 'web-barcodes:'.$limit->key;

        if (RateLimiter::tooManyAttempts($key, $limit->maxAttempts)) {
            return [null, 'limited'];
        }

        RateLimiter::hit($key, $limit->decaySeconds);

        try {
            $found = $this->lookup->find($barcode);
        } catch (OpenFoodFactsUnavailable) {
            return [null, 'unavailable'];
        }

        if (! $found->found) {
            return [null, 'not_found'];
        }

        $fields = Lookup::fields($found);

        return [[
            'barcode' => $barcode,
            'name' => $fields['name'],
            'brand' => $fields['brand'],
            'quantity' => $fields['quantity'],
            'shape' => $fields['shape'],
        ], null];
    }
}
