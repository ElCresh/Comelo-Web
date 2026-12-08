<?php

namespace App\Domain\OpenFoodFacts;

use App\Domain\Barcode;
use App\Domain\PackagingShape;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Asks Open Food Facts for one product, or searches its products by name
 * (data-sources.md, "Open Food Facts").
 */
class Client
{
    private const URL = 'https://world.openfoodfacts.org/api/v2/product/';

    /**
     * Languages whose product name is kept for every product, whatever the language of the
     * person asking: those of the interface, so a household of another language finds its own.
     */
    public const NAME_LANGUAGES = ['it', 'en', 'es'];

    /**
     * The fields of a product that are requested and kept; `last_modified_t` tells how recent the data is.
     *
     * @var list<string>
     */
    public const FIELDS = ['code', 'product_name', 'product_name_it', 'product_name_en', 'product_name_es', 'brands', 'quantity', 'packagings', 'packaging_shapes_tags', 'categories_tags', 'last_modified_t'];

    private const TIMEOUT_SECONDS = 5;

    /**
     * Limiter shared by the whole instance (all people, the jobs and the barcode endpoint),
     * kept under the limit Open Food Facts sets for product requests.
     */
    private const LIMITER = 'off-product';

    /**
     * Full-text search service of Open Food Facts (Search-a-licious).
     */
    private const SEARCH_URL = 'https://search.openfoodfacts.org/search';

    /**
     * Limiter of the name searches, shared by the whole instance and separate from the product
     * requests: Open Food Facts counts searches on their own, with a lower limit.
     */
    private const SEARCH_LIMITER = 'off-search';

    private const SEARCH_RESULTS = 10;

    private const SEARCH_CACHE_DAYS = 7;

    /**
     * Longest text sent to a search on Open Food Facts, in characters.
     */
    private const SEARCH_MAX_LENGTH = 100;

    /**
     * Characters with a meaning in the Lucene query syntax the search service reads.
     */
    private const QUERY_SYNTAX = '#[+\-&|!(){}\[\]^"~*?:\\\\/]+#u';

    /**
     * The Open Food Facts fields of the product, or null when it does not know the code.
     *
     * @return array<string, mixed>|null
     *
     * @throws OpenFoodFactsUnavailable
     */
    public function product(string $barcode): ?array
    {
        $perMinute = (int) config('comelo.off_requests_per_minute');

        if (RateLimiter::tooManyAttempts(self::LIMITER, $perMinute)) {
            throw new OpenFoodFactsUnavailable('Too many requests to Open Food Facts from this instance.');
        }

        RateLimiter::hit(self::LIMITER, 60);

        try {
            $response = Http::withUserAgent((string) config('comelo.off_user_agent'))
                ->acceptJson()
                ->timeout(self::TIMEOUT_SECONDS)
                ->get(self::URL.$barcode, ['fields' => implode(',', self::FIELDS)]);
        } catch (ConnectionException $e) {
            throw new OpenFoodFactsUnavailable('Open Food Facts could not be reached.', previous: $e);
        }

        if ($response->status() === 404) {
            return null;
        }

        if (! $response->successful()) {
            throw new OpenFoodFactsUnavailable('Open Food Facts answered '.$response->status().'.');
        }

        $body = $response->json();

        // Not JSON (an error page, a cut answer): nothing is known about the product.
        if (! is_array($body)) {
            throw new OpenFoodFactsUnavailable('Open Food Facts answered with no JSON.');
        }

        $product = $body['product'] ?? null;

        // A 200 with status 0 (or no product) is how Open Food Facts says "not found".
        if (($body['status'] ?? 1) === 0 || ! is_array($product)) {
            return null;
        }

        return self::project($product);
    }

    /**
     * Only the kept fields of an Open Food Facts product (nothing about its contributors).
     *
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    public static function project(array $document): array
    {
        return array_intersect_key($document, array_flip(self::FIELDS));
    }

    /**
     * Products whose name matches the text, in the person's language when Open Food Facts has
     * it: only those with a product barcode and a name. Answers are cached by text and language.
     *
     * @return list<array{barcode: string, name: string, brand: ?string, quantity: ?string, shape: ?string}>
     *
     * @throws OpenFoodFactsUnavailable
     */
    public function search(string $text, string $locale): array
    {
        $terms = self::searchTerms(mb_substr($text, 0, self::SEARCH_MAX_LENGTH));
        $locale = strtolower($locale);

        if ($terms === '') {
            return [];
        }

        $results = Cache::remember(
            'off-search:'.sha1($locale."\n".$terms),
            now()->addDays(self::SEARCH_CACHE_DAYS),
            fn (): array => $this->askSearch($terms, $locale),
        );

        // Applied after the cache, so a correction shows even in an answer cached days ago.
        return OffCorrections::overlaySearch($results, $locale);
    }

    /**
     * The text as it is searched and cached: lower case, without query syntax, spaces collapsed.
     */
    public static function searchTerms(string $text): string
    {
        $text = mb_strtolower((string) preg_replace(self::QUERY_SYNTAX, ' ', $text));

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * @return list<array{barcode: string, name: string, brand: ?string, quantity: ?string, shape: ?string}>
     *
     * @throws OpenFoodFactsUnavailable
     */
    private function askSearch(string $terms, string $locale): array
    {
        $perMinute = (int) config('comelo.off_searches_per_minute');

        if (RateLimiter::tooManyAttempts(self::SEARCH_LIMITER, $perMinute)) {
            throw new OpenFoodFactsUnavailable('Too many searches on Open Food Facts from this instance.');
        }

        RateLimiter::hit(self::SEARCH_LIMITER, 60);

        $localName = 'product_name_'.$locale;
        $langs = array_values(array_unique([$locale, 'en']));

        try {
            $response = Http::withUserAgent((string) config('comelo.off_user_agent'))
                ->acceptJson()
                ->timeout(self::TIMEOUT_SECONDS)
                ->get(self::SEARCH_URL, [
                    'q' => $terms,
                    'langs' => implode(',', $langs),
                    'fields' => implode(',', ['code', 'product_name', $localName, 'brands', 'quantity', 'packagings', 'categories']),
                    'page_size' => self::SEARCH_RESULTS,
                ]);
        } catch (ConnectionException $e) {
            throw new OpenFoodFactsUnavailable('Open Food Facts could not be reached.', previous: $e);
        }

        if (! $response->successful()) {
            throw new OpenFoodFactsUnavailable('Open Food Facts answered '.$response->status().'.');
        }

        $hits = $response->json('hits');

        if (! is_array($hits)) {
            throw new OpenFoodFactsUnavailable('Open Food Facts answered with no results list.');
        }

        $products = [];

        foreach ($hits as $hit) {
            $product = is_array($hit) ? self::searchHit($hit, $localName) : null;

            if ($product !== null && ! isset($products[$product['barcode']])) {
                $products[$product['barcode']] = $product;
            }
        }

        return array_values($products);
    }

    /**
     * One search result as a product proposal; null without a product barcode or a name.
     *
     * @param  array<mixed>  $hit
     * @return array{barcode: string, name: string, brand: ?string, quantity: ?string, shape: ?string}|null
     */
    private static function searchHit(array $hit, string $localName): ?array
    {
        $barcode = is_string($hit['code'] ?? null) ? Barcode::forProduct($hit['code']) : null;
        $name = self::text($hit[$localName] ?? null, 150) ?? self::text($hit['product_name'] ?? null, 150);

        if ($barcode === null || $name === null) {
            return null;
        }

        // Brands come as taxonomy tags with a language prefix ("xx:barilla").
        $brands = [];
        foreach (is_array($hit['brands'] ?? null) ? $hit['brands'] : [$hit['brands'] ?? null] as $brand) {
            $brand = is_string($brand) ? self::text(preg_replace('/^[a-z]{2}:/', '', $brand), 100) : null;
            if ($brand !== null) {
                $brands[] = $brand;
            }
        }

        $shapes = [];
        foreach (is_array($hit['packagings'] ?? null) ? $hit['packagings'] : [] as $packaging) {
            if (is_array($packaging) && is_string($packaging['shape'] ?? null)) {
                $shapes[] = $packaging['shape'];
            }
        }

        $categories = array_values(array_filter(is_array($hit['categories'] ?? null) ? $hit['categories'] : [], is_string(...)));

        return [
            'barcode' => $barcode,
            'name' => $name,
            'brand' => $brands === [] ? null : mb_substr(implode(', ', array_unique($brands)), 0, 100),
            'quantity' => self::text($hit['quantity'] ?? null, 50),
            'shape' => PackagingShape::fromOpenFoodFacts($shapes, $categories),
        ];
    }

    private static function text(mixed $value, int $length): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return mb_substr(trim($value), 0, $length);
    }
}
