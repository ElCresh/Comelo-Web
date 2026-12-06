<?php

namespace App\Domain\Sync;

use App\Models\Household;
use App\Models\Item;
use App\Models\Place;
use App\Models\Product;
use App\Models\ProductAlias;
use Illuminate\Support\Collection;

/**
 * Current state of the rows of a household changed after a cursor (seq > cursor).
 */
class ChangeSet
{
    /**
     * @return array{
     *     places: Collection<int, Place>,
     *     products: Collection<int, Product>,
     *     items: Collection<int, Item>,
     *     product_aliases: Collection<int, ProductAlias>,
     *     deleted_places: list<string>,
     * }
     */
    public function since(Household $household, int $cursor): array
    {
        return [
            'places' => Place::whereBelongsTo($household)->where('seq', '>', $cursor)->orderBy('seq')->get(),
            'products' => Product::whereBelongsTo($household)->where('seq', '>', $cursor)->orderBy('seq')->get(),
            // Closed items too, so devices can drop them.
            'items' => Item::whereBelongsTo($household)->where('seq', '>', $cursor)->orderBy('seq')->get(),
            'product_aliases' => ProductAlias::where('household_id', $household->getKey())
                ->where('seq', '>', $cursor)->orderBy('seq')->get(),
            'deleted_places' => Place::onlyTrashed()->whereBelongsTo($household)->where('seq', '>', $cursor)
                ->orderBy('seq')->pluck('id')->all(),
        ];
    }
}
