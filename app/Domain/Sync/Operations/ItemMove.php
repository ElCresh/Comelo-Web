<?php

namespace App\Domain\Sync\Operations;

use App\Domain\Sync\IdRegistry;
use App\Domain\Sync\ItemGroup;
use App\Domain\Sync\Outcome;
use App\Domain\Sync\Sequence;
use App\Models\Household;
use App\Models\Item;
use App\Models\Place;
use Carbon\CarbonImmutable;

/**
 * item.move: moves packages of the item, then of its identical items, to another place. Check
 * order: item_closed (no identical item left), place_deleted, unknown_place, same_place,
 * target_mismatch, id_conflict.
 *
 * An existing target must be identical to the item in the destination (same product,
 * expiry and counts_pieces, both not opened); it is incremented and reopened if closed. Otherwise the target is
 * created with the fields of the item, opening included.
 */
class ItemMove implements OperationHandler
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

        if ($this->group->available($household, $item) === 0) {
            return Outcome::rejected('item_closed');
        }

        $place = Place::withTrashed()->whereBelongsTo($household)->find($data['place_id']);

        if ($place?->trashed()) {
            return Outcome::rejected('place_deleted');
        }

        if ($place === null) {
            return Outcome::rejected('unknown_place');
        }

        if ($place->getKey() === $item->place_id) {
            return Outcome::rejected('same_place');
        }

        $targetId = $data['target_item_id'];
        $target = Item::whereBelongsTo($household)->find($targetId);

        if ($target !== null && ! self::identical($item, $target, $place)) {
            return Outcome::rejected('target_mismatch');
        }

        if ($target === null && $this->ids->usedElsewhere($household, $targetId)) {
            return Outcome::rejected('id_conflict');
        }

        $count = $data['count'];
        $moved = $this->group->take($household, $item, $count, $now);

        if ($target !== null) {
            $target->forceFill([
                'count' => $target->count + $moved,
                'closed_at' => null,
                'seq' => $this->sequence->next($household),
            ])->save();
        } else {
            Item::create([
                'id' => $targetId,
                'household_id' => $household->getKey(),
                'product_id' => $item->product_id,
                'place_id' => $place->getKey(),
                'count' => $moved,
                'expiry_date' => $item->expiry_date,
                'expiry_month_only' => $item->expiry_month_only,
                'opened_on' => $item->opened_on,
                'opened_shelf_life_days' => $item->opened_shelf_life_days,
                'counts_pieces' => $item->counts_pieces,
                'closed_at' => null,
                'created_at' => $now,
                'seq' => $this->sequence->next($household),
            ]);
        }

        return $moved < $count ? Outcome::reduced('insufficient_count', $moved) : Outcome::applied(null, $moved);
    }

    /**
     * Whether the target is identical to the item in the destination place.
     */
    private static function identical(Item $item, Item $target, Place $place): bool
    {
        return $target->product_id === $item->product_id
            && $target->expiry_date === $item->expiry_date
            && $target->expiry_month_only === $item->expiry_month_only
            && $target->counts_pieces === $item->counts_pieces
            && $target->place_id === $place->getKey()
            && $target->opened_on === null
            && $item->opened_on === null;
    }
}
