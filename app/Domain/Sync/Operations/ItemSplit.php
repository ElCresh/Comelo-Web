<?php

namespace App\Domain\Sync\Operations;

use App\Domain\Sync\IdRegistry;
use App\Domain\Sync\Outcome;
use App\Domain\Sync\Sequence;
use App\Models\Household;
use App\Models\Item;
use Carbon\CarbonImmutable;

/**
 * item.split: turns an item that counts packages into one that counts pieces of
 * units_per_package each, trusting the value sent. Check order: unknown_item, item_closed (no
 * spill-over to identical items), already_split, id_conflict (opened items only).
 *
 * An item that is not opened is split in place: count x units_per_package. An opened item stays
 * one opened piece and the other units_per_package - 1 pieces go to a new unopened item
 * new_item_id with the same product, place and expiry.
 */
class ItemSplit implements OperationHandler
{
    public function __construct(
        private readonly IdRegistry $ids,
        private readonly Sequence $sequence,
    ) {}

    public function apply(Household $household, array $data, CarbonImmutable $now): Outcome
    {
        $item = Item::whereBelongsTo($household)->find($data['item_id']);

        if ($item === null) {
            return Outcome::rejected('unknown_item');
        }

        if ($item->closed_at !== null) {
            return Outcome::rejected('item_closed');
        }

        if ($item->counts_pieces) {
            return Outcome::rejected('already_split');
        }

        $units = $data['units_per_package'];

        if ($item->opened_on !== null) {
            $newId = $data['new_item_id'];

            if (Item::whereBelongsTo($household)->whereKey($newId)->exists() || $this->ids->usedElsewhere($household, $newId)) {
                return Outcome::rejected('id_conflict');
            }

            Item::create([
                'id' => $newId,
                'household_id' => $household->getKey(),
                'product_id' => $item->product_id,
                'place_id' => $item->place_id,
                'count' => $units - 1,
                'expiry_date' => $item->expiry_date,
                'expiry_month_only' => $item->expiry_month_only,
                'opened_on' => null,
                'opened_shelf_life_days' => null,
                'counts_pieces' => true,
                'closed_at' => null,
                'created_at' => $now,
                'seq' => $this->sequence->next($household),
            ]);

            $pieces = $units;
        } else {
            $item->count *= $units;
            $pieces = $item->count;
        }

        $item->forceFill([
            'counts_pieces' => true,
            'seq' => $this->sequence->next($household),
        ])->save();

        return Outcome::applied(null, $pieces);
    }
}
