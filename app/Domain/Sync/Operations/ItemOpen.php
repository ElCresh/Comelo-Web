<?php

namespace App\Domain\Sync\Operations;

use App\Domain\Sync\IdRegistry;
use App\Domain\Sync\ItemGroup;
use App\Domain\Sync\Outcome;
use App\Domain\Sync\Sequence;
use App\Models\Household;
use App\Models\Item;
use App\Models\Product;
use Carbon\CarbonImmutable;

/**
 * item.open: takes one package from the item into a new opened item. A closed item opens a
 * package of its oldest identical item instead. Check order: item_closed (no identical item
 * left), already_opened, id_conflict.
 *
 * The opened item takes the given opened shelf life, or the product's last used one; a given
 * value also becomes the product's last used one.
 */
class ItemOpen implements OperationHandler
{
    public function __construct(
        private readonly ItemGroup $group,
        private readonly IdRegistry $ids,
        private readonly Sequence $sequence,
    ) {}

    public function apply(Household $household, array $data, CarbonImmutable $now): Outcome
    {
        $item = Item::whereBelongsTo($household)->find($data['item_id']);

        if ($item === null) {
            return Outcome::rejected('unknown_item');
        }

        $origin = $item->closed_at === null ? $item : $this->group->members($household, $item)->get(1);

        if ($origin === null) {
            return Outcome::rejected('item_closed');
        }

        if ($origin->opened_on !== null) {
            return Outcome::rejected('already_opened');
        }

        $newId = $data['new_item_id'];

        if (Item::whereBelongsTo($household)->whereKey($newId)->exists() || $this->ids->usedElsewhere($household, $newId)) {
            return Outcome::rejected('id_conflict');
        }

        $product = Product::whereBelongsTo($household)->find($origin->product_id);
        $shelfLife = $data['opened_shelf_life_days'] ?? null;
        $left = $origin->count - 1;

        $origin->forceFill([
            'count' => $left,
            'closed_at' => $left === 0 ? $now : null,
            'seq' => $this->sequence->next($household),
        ])->save();

        Item::create([
            'id' => $newId,
            'household_id' => $household->getKey(),
            'product_id' => $origin->product_id,
            'place_id' => $origin->place_id,
            'count' => 1,
            'expiry_date' => $origin->expiry_date,
            'expiry_month_only' => $origin->expiry_month_only,
            'opened_on' => $data['opened_on'],
            'opened_shelf_life_days' => $shelfLife ?? $product?->opened_shelf_life_days,
            'counts_pieces' => $origin->counts_pieces,
            'closed_at' => null,
            'created_at' => $now,
            'seq' => $this->sequence->next($household),
        ]);

        if ($shelfLife !== null && $product !== null) {
            $product->forceFill([
                'opened_shelf_life_days' => $shelfLife,
                'seq' => $this->sequence->next($household),
            ])->save();
        }

        return Outcome::applied(null, 1);
    }
}
