<?php

namespace App\Domain\Pantry;

use App\Domain\EffectiveExpiry;
use App\Domain\PackageQuantity;
use App\Domain\PackagingShape;
use App\Domain\PieceName;
use App\Models\Household;
use App\Models\Item;
use App\Models\User;
use App\Support\Urgency;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\App;
use Throwable;

/**
 * Reads the pantry of a household for one person: the "use soon" showcase and the pad with every
 * place. Identical items make one line; "today" is the person's day, in their time zone.
 */
class PantryView
{
    public function __invoke(Household $household, User $user, ?CarbonInterface $now = null): PantryData
    {
        $today = $this->today($user, $now ?? CarbonImmutable::now());

        $places = $household->places()
            ->orderBy('position')
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $items = Item::whereBelongsTo($household)
            ->whereNull('closed_at')
            ->whereIn('place_id', $places->modelKeys())
            ->with('product')
            ->get()
            ->sort(fn (Item $a, Item $b): int => strcmp(self::instant($a), self::instant($b)) ?: strcmp($a->getKey(), $b->getKey()));

        $rows = $items
            ->groupBy(fn (Item $item): string => self::groupKey($item))
            ->map(fn ($group) => $this->row($group->values()->all(), $today, (int) $user->showcase_threshold_days))
            ->values();

        $byPlace = $rows->groupBy(fn (PantryRow $row): string => $row->placeId);

        return new PantryData(
            household: $household,
            cursor: (int) $household->last_seq,
            showcase: $rows->filter(fn (PantryRow $row): bool => $row->inShowcase())
                ->sort(self::compare(...))
                ->values()
                ->all(),
            places: $places->map(fn ($place): array => [
                'place' => $place,
                'rows' => ($byPlace[$place->getKey()] ?? collect())->sort(self::compare(...))->values()->all(),
            ])->all(),
        );
    }

    /**
     * By effective expiry (undated last), then by name without regard to case, then by key.
     */
    private static function compare(PantryRow $a, PantryRow $b): int
    {
        if ($a->expiry !== $b->expiry) {
            if ($a->expiry === null) {
                return 1;
            }
            if ($b->expiry === null) {
                return -1;
            }

            return strcmp($a->expiry, $b->expiry);
        }

        return strcmp(mb_strtolower($a->name), mb_strtolower($b->name)) ?: strcmp($a->key, $b->key);
    }

    /**
     * Identical items share a key; an opened item is a line of its own. Items that count
     * packages and items that count pieces are never identical.
     */
    private static function groupKey(Item $item): string
    {
        if ($item->opened_on !== null) {
            return 'opened|'.$item->getKey();
        }

        return implode('|', [
            'closed',
            $item->product_id,
            $item->place_id,
            $item->expiry_date ?? '',
            $item->expiry_month_only ? '1' : '0',
            $item->counts_pieces ? 'pieces' : 'packages',
        ]);
    }

    /**
     * @param  list<Item>  $items  oldest first
     */
    private function row(array $items, string $today, int $threshold): PantryRow
    {
        $first = $items[0];
        $product = $first->product;
        $name = $product->name ?? $product->barcode ?? __('Unnamed product');
        $count = array_sum(array_map(fn (Item $item): int => $item->count, $items));

        $expiry = EffectiveExpiry::of($first->expiry_date, $first->expiry_month_only, $first->opened_on, $first->opened_shelf_life_days);
        $printed = EffectiveExpiry::of($first->expiry_date, $first->expiry_month_only, null, null);
        $days = $expiry === null ? null : (int) round(CarbonImmutable::parse($today, 'UTC')->diffInDays(CarbonImmutable::parse($expiry, 'UTC'), false));

        $urgency = match (true) {
            $days === null => Urgency::None,
            $days < 0 => Urgency::Expired,
            $days === 0 => Urgency::Today,
            $days === 1 => Urgency::Tomorrow,
            $days <= $threshold => Urgency::Soon,
            default => Urgency::Later,
        };

        $label = match ($urgency) {
            Urgency::Soon => __('in :count days', ['count' => $days]),
            Urgency::Later => CarbonImmutable::parse($expiry, 'UTC')->locale(App::getLocale())->isoFormat(
                $first->expiry_month_only && $expiry === $printed ? 'MMM YYYY' : 'll'
            ),
            default => null,
        };

        $description = $product->package_description;
        $shape = PackagingShape::resolve($product->shape, $product->off_shape);
        $quantity = match (true) {
            $first->counts_pieces => PieceName::amountOf($shape, $count, PackageQuantity::unitQuantity($description)),
            // Several packs: "2 packs of 250 g", "2 packs of 2 × 125 g" for a multipack, or just
            // "3 packs" without a quantity.
            $count > 1 && filled($description) => trans_choice(
                ':count pack of :quantity|:count packs of :quantity',
                $count,
                ['quantity' => PackageQuantity::units($description) !== null
                    ? PackageQuantity::units($description).' × '.PackageQuantity::unitQuantity($description)
                    : $description],
            ),
            $count > 1 => trans_choice(':count pack|:count packs', $count),
            default => $description,
        };

        $listQuantity = $first->counts_pieces ? PieceName::amount($shape, $count) : $quantity;

        return new PantryRow(
            key: $first->getKey(),
            items: $items,
            itemIds: array_map(fn (Item $item): string => $item->getKey(), $items),
            product: $product,
            placeId: $first->place_id,
            name: $name,
            brand: filled($product->brand) ? $product->brand : null,
            shape: $shape,
            count: $count,
            countsPieces: (bool) $first->counts_pieces,
            quantity: $quantity,
            listQuantity: $listQuantity,
            expiryDate: $first->expiry_date,
            monthOnly: $first->expiry_month_only,
            openedOn: $first->opened_on,
            opened: $first->opened_on !== null,
            expiry: $expiry,
            urgency: $urgency,
            expiryLabel: $label,
            // The brand is searched too: "lidl" finds the products of that brand.
            searchName: PantryRow::searchKey(trim($name.' '.$product->brand)),
        );
    }

    /**
     * The person's calendar day at $now, as Y-m-d.
     */
    private function today(User $user, CarbonInterface $now): string
    {
        try {
            return CarbonImmutable::instance($now)->setTimezone($user->timezone ?: 'UTC')->toDateString();
        } catch (Throwable) {
            return CarbonImmutable::instance($now)->setTimezone('UTC')->toDateString();
        }
    }

    /**
     * Creation instant, comparable as a string.
     */
    private static function instant(Item $item): string
    {
        return $item->created_at?->format('Y-m-d H:i:s.u') ?? '';
    }
}
