<?php

namespace App\Domain\OpenFoodFacts;

use App\Models\OffProduct;

/**
 * Asks Open Food Facts again for a cached product and replaces only its data and the time of
 * the check: the corrections stay, the ratification drops when a correctable field changes
 * (OffCacheUpdate). It goes through the same client as every other request, so the limit of the
 * instance applies. When the data changed, the households that have the product are updated
 * (PropagateOffProducts); when a code not found before is found, the households whose products
 * wait for it get the completion. When Open Food Facts no longer has the code or does not
 * answer, the row stays as it is: a product found once never becomes "not found" here.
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

        $result = (new OffCacheUpdate)->apply($product, $data, 'reload');

        if (in_array($result, [OffCacheResult::Updated, OffCacheResult::Found], true)) {
            PropagateOffProducts::dispatchForBarcodes([$product->barcode]);
        }

        if ($result === OffCacheResult::Found) {
            CompleteProducts::dispatchForPending([$product->barcode]);
        }

        return ReloadResult::Updated;
    }
}
