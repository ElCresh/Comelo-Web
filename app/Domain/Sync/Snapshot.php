<?php

namespace App\Domain\Sync;

use App\Models\Household;
use App\Models\Item;
use App\Models\Place;
use App\Models\Product;
use App\Models\ProductAlias;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Full state of a household: places that are not deleted, every product and product alias,
 * and only the items that are not closed.
 */
class Snapshot
{
    /**
     * Rows and cursor are read under the household lock used by sync, so the cursor matches
     * the rows exactly.
     *
     * @return array{
     *     cursor: int,
     *     places: Collection<int, Place>,
     *     products: Collection<int, Product>,
     *     items: Collection<int, Item>,
     *     product_aliases: Collection<int, ProductAlias>,
     * }
     */
    public function read(Household $household): array
    {
        return DB::transaction(function () use ($household): array {
            $locked = Household::whereKey($household->getKey())->lockForUpdate()->firstOrFail();

            return [
                'cursor' => $locked->last_seq,
                'places' => Place::whereBelongsTo($locked)->orderBy('position')->orderBy('name')->orderBy('id')->get(),
                'products' => Product::whereBelongsTo($locked)->orderBy('id')->get(),
                'items' => Item::whereBelongsTo($locked)->whereNull('closed_at')->orderBy('created_at')->orderBy('id')->get(),
                'product_aliases' => ProductAlias::where('household_id', $locked->getKey())->orderBy('old_product_id')->get(),
            ];
        });
    }
}
