<?php

namespace App\Domain\OpenFoodFacts;

use App\Models\OffProduct;
use Illuminate\Support\Facades\Date;

/**
 * Asks Open Food Facts again for a cached product and replaces only its data and the time of
 * the check: corrections and ratification stay. It goes through the same client as every other
 * request, so the limit of the instance applies. When the data changed, the households that have
 * the product are updated (PropagateOffProducts). When Open Food Facts no longer has the code or
 * does not answer, the row stays as it is: a product found once never becomes "not found" here.
 */
class ReloadOffProduct
{
    public function __construct(private readonly Client $client) {}

    public function __invoke(OffProduct $product): ReloadResult
    {
        try {
            $data = $this->client->product($product->barcode);
        } catch (OpenFoodFactsUnavailable) {
            return ReloadResult::Unavailable;
        }

        if ($data === null) {
            return ReloadResult::NotFound;
        }

        // A row that was "not found" has data now; otherwise only a different answer matters.
        $changed = ! $product->found || $product->data != $data;

        $product->data = $data;
        $product->fetched_at = Date::now();
        // A row that was "not found" has an answer now.
        $product->found = true;
        $product->save();

        if ($changed) {
            PropagateOffProducts::dispatchForBarcodes([$product->barcode]);
        }

        return ReloadResult::Updated;
    }
}
