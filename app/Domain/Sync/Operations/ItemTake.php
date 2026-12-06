<?php

namespace App\Domain\Sync\Operations;

use App\Domain\Sync\ItemGroup;
use App\Domain\Sync\Outcome;
use App\Models\Household;
use App\Models\Item;
use Carbon\CarbonImmutable;

/**
 * Takes packages out of an item: item.consume, item.discard and item.remove have the same
 * effect, their type only tells consumed, wasted and removed apart in the statistics.
 *
 * The packages come from the item and then from its identical items. item_closed only when
 * the whole group has none; reduced insufficient_count when it has fewer than asked.
 */
abstract class ItemTake implements OperationHandler
{
    public function __construct(private readonly ItemGroup $group) {}

    public function apply(Household $household, array $data, CarbonImmutable $now): Outcome
    {
        $item = Item::whereBelongsTo($household)->find($data['item_id']);

        if ($item === null) {
            return Outcome::rejected('unknown_item');
        }

        if ($this->group->available($household, $item) === 0) {
            return Outcome::rejected('item_closed');
        }

        $taken = $this->group->take($household, $item, $data['count'], $now);

        return $taken < $data['count'] ? Outcome::reduced('insufficient_count', $taken) : Outcome::applied(null, $taken);
    }
}
