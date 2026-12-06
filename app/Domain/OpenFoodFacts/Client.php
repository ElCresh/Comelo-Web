<?php

namespace App\Domain\OpenFoodFacts;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Asks Open Food Facts for one product (data-sources.md, "Open Food Facts").
 */
class Client
{
    private const URL = 'https://world.openfoodfacts.org/api/v2/product/';

    private const FIELDS = ['code', 'product_name', 'brands', 'quantity', 'packagings', 'packaging_shapes_tags', 'categories_tags'];

    private const TIMEOUT_SECONDS = 5;

    /**
     * Limiter shared by the whole instance (all people, the jobs and the barcode endpoint),
     * kept under the limit Open Food Facts sets for product requests.
     */
    private const LIMITER = 'off-product';

    /**
     * The Open Food Facts fields of the product, or null when it does not know the code.
     *
     * @return array<string, mixed>|null
     *
     * @throws OpenFoodFactsUnavailable
     */
    public function product(string $barcode): ?array
    {
        $perMinute = (int) config('entro.off_requests_per_minute');

        if (RateLimiter::tooManyAttempts(self::LIMITER, $perMinute)) {
            throw new OpenFoodFactsUnavailable('Too many requests to Open Food Facts from this instance.');
        }

        RateLimiter::hit(self::LIMITER, 60);

        try {
            $response = Http::withUserAgent((string) config('entro.off_user_agent'))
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

        return array_intersect_key($product, array_flip(self::FIELDS));
    }
}
