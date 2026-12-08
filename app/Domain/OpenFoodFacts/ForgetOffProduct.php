<?php

namespace App\Domain\OpenFoodFacts;

use App\Models\Household;
use App\Models\OffProduct;
use App\Models\Product;
use Illuminate\Support\Facades\App;

/**
 * Deletes the cached row of a code, with its corrections and ratification, so the next lookup
 * asks Open Food Facts again; the households whose products with that code still wait for the
 * completion get it queued now, as after a sync.
 */
class ForgetOffProduct
{
    public function __invoke(string $barcode): void
    {
        OffProduct::whereKey($barcode)->delete();

        $households = Product::where('barcode', $barcode)
            ->whereNull('off_completed_at')
            ->whereIn('household_id', Household::query()->select('id'))
            ->distinct()
            ->pluck('household_id');

        foreach ($households as $householdId) {
            if (config('queue.default') === 'sync') {
                CompleteProducts::dispatchAfterResponse($householdId, 1, App::getLocale());
            } else {
                CompleteProducts::dispatch($householdId, 1, App::getLocale())->afterCommit();
            }
        }
    }
}
