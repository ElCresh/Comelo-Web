<?php

namespace App\Domain\Sync\Operations;

use App\Domain\Sync\IdRegistry;
use App\Domain\Sync\Outcome;
use App\Domain\Sync\Sequence;
use App\Models\Household;
use App\Models\Item;
use App\Models\Place;
use App\Models\Product;
use Carbon\CarbonImmutable;

/**
 * item.add: adds to an existing item (item_opened if it is opened), reopening it if it was
 * closed; otherwise creates it, in the check order id_conflict, unknown_product,
 * unknown_place; counts_pieces is only read on creation (false when absent). A deleted place
 * of the item is restored (applied place_restored). Additions are never lost.
 */
class ItemAdd implements OperationHandler
{
    public function __construct(
        private readonly IdRegistry $ids,
        private readonly Sequence $sequence,
    ) {}

    public function apply(Household $household, array $data, CarbonImmutable $now): Outcome
    {
        $count = $data['count'];
        $item = Item::whereBelongsTo($household)->find($data['item_id']);

        if ($item !== null) {
            if ($item->opened_on !== null) {
                return Outcome::rejected('item_opened');
            }

            // Product, place and expiry of data are ignored: the item keeps its own.
            $item->forceFill([
                'count' => $item->count + $count,
                'closed_at' => null,
                'seq' => $this->sequence->next($household),
            ])->save();

            $place = Place::withTrashed()->whereBelongsTo($household)->find($item->place_id);

            return $this->restore($household, $place) ? Outcome::applied('place_restored', $count) : Outcome::applied(null, $count);
        }

        if ($this->ids->usedElsewhere($household, $data['item_id'])) {
            return Outcome::rejected('id_conflict');
        }

        if (! Product::whereBelongsTo($household)->whereKey($data['product_id'])->exists()) {
            return Outcome::rejected('unknown_product');
        }

        $place = Place::withTrashed()->whereBelongsTo($household)->find($data['place_id']);

        if ($place === null) {
            return Outcome::rejected('unknown_place');
        }

        $restored = $this->restore($household, $place);
        [$expiryDate, $monthOnly] = self::expiry($data['expiry_date'] ?? null, $data['expiry_month_only'] ?? false);

        Item::create([
            'id' => $data['item_id'],
            'household_id' => $household->getKey(),
            'product_id' => $data['product_id'],
            'place_id' => $place->getKey(),
            'count' => $count,
            'expiry_date' => $expiryDate,
            'expiry_month_only' => $monthOnly,
            'opened_on' => null,
            'opened_shelf_life_days' => null,
            'counts_pieces' => $data['counts_pieces'] ?? false,
            'closed_at' => null,
            'created_at' => $now,
            'seq' => $this->sequence->next($household),
        ]);

        return $restored ? Outcome::applied('place_restored', $count) : Outcome::applied(null, $count);
    }

    /**
     * Normalized expiry: no date is never month-only; a month-only date is the first day of
     * its month.
     *
     * @return array{?string, bool}
     */
    public static function expiry(?string $date, bool $monthOnly): array
    {
        if ($date === null) {
            return [null, false];
        }

        return $monthOnly ? [substr($date, 0, 8).'01', true] : [$date, false];
    }

    /**
     * Restores a deleted place with a new seq; returns whether it was deleted.
     */
    private function restore(Household $household, ?Place $place): bool
    {
        if ($place === null || ! $place->trashed()) {
            return false;
        }

        $place->forceFill([
            'deleted_at' => null,
            'seq' => $this->sequence->next($household),
        ])->save();

        return true;
    }
}
