<?php

namespace App\Domain\Sync;

use App\Models\Household;
use App\Models\Item;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Identical items are shown as one row on the devices, which take from the oldest one. When a
 * movement finds its item closed or short, the rest comes from the other items of the row, so
 * that the operations of two devices on the same row are never lost.
 *
 * Two items are identical when they have the same product, place, expiry and counts_pieces, and
 * neither is opened nor closed. Opened items are never grouped.
 */
class ItemGroup
{
    public function __construct(private readonly Sequence $sequence) {}

    /**
     * The item itself, then its identical items of the household, oldest first: created_at,
     * then id. An opened item is its own group.
     *
     * @return Collection<int, Item>
     */
    public function members(Household $household, Item $item): Collection
    {
        if ($item->opened_on !== null) {
            return collect([$item]);
        }

        $query = Item::whereBelongsTo($household)
            ->whereKeyNot($item->getKey())
            ->where('product_id', $item->product_id)
            ->where('place_id', $item->place_id)
            ->where('expiry_month_only', $item->expiry_month_only)
            ->where('counts_pieces', $item->counts_pieces)
            ->whereNull('opened_on')
            ->whereNull('closed_at');

        $item->expiry_date === null
            ? $query->whereNull('expiry_date')
            : $query->where('expiry_date', $item->expiry_date);

        $identical = $query->get()
            ->sort(fn (Item $a, Item $b): int => strcmp(self::instant($a), self::instant($b)) ?: strcmp($a->getKey(), $b->getKey()))
            ->values();

        return collect([$item])->concat($identical);
    }

    /**
     * Packages left in the group of the item.
     */
    public function available(Household $household, Item $item): int
    {
        return $this->members($household, $item)
            ->sum(fn (Item $member): int => $member->closed_at === null ? $member->count : 0);
    }

    /**
     * Takes up to $count packages from the group of the item, in order; every item touched
     * gets a new seq and is closed when it reaches 0. Returns the number of packages taken.
     */
    public function take(Household $household, Item $item, int $count, CarbonImmutable $now): int
    {
        $taken = 0;

        foreach ($this->members($household, $item) as $member) {
            if ($taken === $count) {
                break;
            }

            if ($member->closed_at !== null) {
                continue;
            }

            $k = min($count - $taken, $member->count);
            $left = $member->count - $k;

            $member->forceFill([
                'count' => $left,
                'closed_at' => $left === 0 ? $now : null,
                'seq' => $this->sequence->next($household),
            ])->save();

            $taken += $k;
        }

        return $taken;
    }

    /**
     * Creation instant, comparable as a string.
     */
    private static function instant(Item $item): string
    {
        return $item->created_at->format('Y-m-d H:i:s.u');
    }
}
