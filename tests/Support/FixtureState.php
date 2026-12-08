<?php

namespace Tests\Support;

use App\Domain\PackagingShape;
use App\Domain\Sync\Sequence;
use App\Models\Household;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Loads and reads a household in the state format of the shared sync fixtures
 * (api/fixtures/sync/fixture.schema.json): every list ordered by id.
 */
final class FixtureState
{
    /**
     * Time given to rows whose fixture has no timestamp (deleted_at, operations).
     */
    private const BEFORE = '2026-11-01 00:00:00';

    /**
     * Creates a household with an owner and the given state.
     *
     * Entity and operation ids of another household (other_household_ids) become operations of
     * a second household with another owner: ids are global, so any table would do.
     *
     * @param  array<string, mixed>  $state
     */
    public static function load(array $state): Household
    {
        $household = Household::factory()->withOwner(User::factory()->create())->create();
        $owner = $household->members()->first();
        $sequence = app(Sequence::class);

        foreach ([[$state['places'], null], [$state['deleted_places'], self::BEFORE]] as [$places, $deletedAt]) {
            foreach ($places as $place) {
                DB::table('places')->insert([
                    'id' => $place['id'],
                    'household_id' => $household->id,
                    'name' => $place['name'],
                    'type' => $place['type'],
                    'position' => $place['position'],
                    'seq' => $sequence->next($household),
                    'created_at' => self::BEFORE,
                    'updated_at' => self::BEFORE,
                    'deleted_at' => $deletedAt,
                ]);
            }
        }

        foreach ($state['products'] as $product) {
            DB::table('products')->insert([
                'id' => $product['id'],
                'household_id' => $household->id,
                'barcode' => $product['barcode'],
                'name' => $product['name'],
                'brand' => $product['brand'],
                'package_description' => $product['package_description'],
                'shape' => $product['shape'],
                'off_shape' => self::offShape($product),
                'typical_shelf_life_days' => $product['typical_shelf_life_days'],
                'opened_shelf_life_days' => $product['opened_shelf_life_days'],
                'units_per_package' => $product['units_per_package'],
                'seq' => $sequence->next($household),
                'created_at' => self::BEFORE,
                'updated_at' => self::BEFORE,
            ]);
        }

        foreach ($state['product_aliases'] as $alias) {
            DB::table('product_aliases')->insert([
                'household_id' => $household->id,
                'old_product_id' => $alias['old_product_id'],
                'product_id' => $alias['product_id'],
                'seq' => $sequence->next($household),
                'created_at' => self::BEFORE,
            ]);
        }

        foreach ($state['items'] as $item) {
            $createdAt = Carbon::parse($item['created_at'])->utc()->format('Y-m-d H:i:s');

            DB::table('items')->insert([
                'id' => $item['id'],
                'household_id' => $household->id,
                'product_id' => $item['product_id'],
                'place_id' => $item['place_id'],
                'count' => $item['count'],
                'expiry_date' => $item['expiry_date'],
                'expiry_month_only' => $item['expiry_month_only'],
                'opened_on' => $item['opened_on'],
                'opened_shelf_life_days' => $item['opened_shelf_life_days'],
                'counts_pieces' => $item['counts_pieces'],
                'closed_at' => $item['closed'] ? $createdAt : null,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
                'seq' => $sequence->next($household),
            ]);
        }

        self::insertOperations($household, $owner->id, $state['applied_operation_ids']);

        if ($state['other_household_ids'] !== []) {
            $otherOwner = User::factory()->create();
            $other = Household::factory()->withOwner($otherOwner)->create();
            self::insertOperations($other, $otherOwner->id, $state['other_household_ids']);
        }

        return $household->refresh();
    }

    /**
     * Reads the household back in the fixture state format.
     *
     * @param  list<string>  $offShapeProductIds  Products whose expected state carries the
     *                                            fixture-only field off_shape.
     * @return array<string, mixed>
     */
    public static function read(Household $household, array $offShapeProductIds = []): array
    {
        $place = fn (object $row): array => [
            'id' => $row->id,
            'name' => $row->name,
            'type' => $row->type,
            'position' => (int) $row->position,
        ];

        $rows = fn (string $table) => DB::table($table)->where('household_id', $household->id);

        $products = $rows('products')->orderBy('id')->get()->map(function (object $row) use ($offShapeProductIds): array {
            $product = [
                'id' => $row->id,
                'barcode' => $row->barcode,
                'name' => $row->name,
                'brand' => $row->brand,
                'package_description' => $row->package_description,
                'shape' => $row->shape,
                'resolved_shape' => PackagingShape::resolve($row->shape, $row->off_shape),
                'typical_shelf_life_days' => self::intOrNull($row->typical_shelf_life_days),
                'opened_shelf_life_days' => self::intOrNull($row->opened_shelf_life_days),
                'units_per_package' => self::intOrNull($row->units_per_package),
            ];

            if (in_array($row->id, $offShapeProductIds, true)) {
                $product['off_shape'] = $row->off_shape;
            }

            return $product;
        });

        $items = $rows('items')->orderBy('id')->get()->map(fn (object $row): array => [
            'id' => $row->id,
            'product_id' => $row->product_id,
            'place_id' => $row->place_id,
            'count' => (int) $row->count,
            'expiry_date' => $row->expiry_date === null ? null : substr($row->expiry_date, 0, 10),
            'expiry_month_only' => (bool) $row->expiry_month_only,
            'opened_on' => $row->opened_on === null ? null : substr($row->opened_on, 0, 10),
            'opened_shelf_life_days' => self::intOrNull($row->opened_shelf_life_days),
            'closed' => $row->closed_at !== null,
            'counts_pieces' => (bool) $row->counts_pieces,
            'created_at' => Carbon::parse($row->created_at)->utc()->format('Y-m-d\TH:i:s\Z'),
        ]);

        return [
            'places' => $rows('places')->whereNull('deleted_at')->orderBy('id')->get()->map($place)->all(),
            'deleted_places' => $rows('places')->whereNotNull('deleted_at')->orderBy('id')->get()->map($place)->all(),
            'products' => $products->all(),
            'items' => $items->all(),
            'product_aliases' => $rows('product_aliases')->orderBy('old_product_id')->get()
                ->map(fn (object $row): array => ['old_product_id' => $row->old_product_id, 'product_id' => $row->product_id])
                ->all(),
            'applied_operation_ids' => $rows('operations')->orderBy('id')->pluck('id')->all(),
            'other_household_ids' => DB::table('operations')->where('household_id', '!=', $household->id)
                ->orderBy('id')->pluck('id')->all(),
        ];
    }

    /**
     * Orders the lists of a fixture state like read() does.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public static function normalize(array $state): array
    {
        foreach (['places', 'deleted_places', 'products', 'items'] as $key) {
            $state[$key] = collect($state[$key])->sortBy('id', SORT_STRING)->values()->all();
        }

        $state['product_aliases'] = collect($state['product_aliases'])->sortBy('old_product_id', SORT_STRING)->values()->all();
        sort($state['applied_operation_ids'], SORT_STRING);
        sort($state['other_household_ids'], SORT_STRING);

        return $state;
    }

    /**
     * Ids of the products of a state that carry the fixture-only field off_shape.
     *
     * @param  array<string, mixed>  $state
     * @return list<string>
     */
    public static function offShapeProductIds(array $state): array
    {
        return collect($state['products'])->filter(fn (array $p) => array_key_exists('off_shape', $p))->pluck('id')->values()->all();
    }

    /**
     * The off shape of a fixture product: its off_shape field when present; otherwise, for a
     * product without a user shape, a resolved shape other than generic (as the reference
     * implementation reads it).
     *
     * @param  array<string, mixed>  $product
     */
    private static function offShape(array $product): ?string
    {
        if (array_key_exists('off_shape', $product)) {
            return $product['off_shape'];
        }

        return $product['shape'] === null && $product['resolved_shape'] !== 'generic' ? $product['resolved_shape'] : null;
    }

    /**
     * @param  list<string>  $ids
     */
    private static function insertOperations(Household $household, int $userId, array $ids): void
    {
        foreach ($ids as $id) {
            DB::table('operations')->insert([
                'id' => $id,
                'household_id' => $household->id,
                'user_id' => $userId,
                'type' => 'place.create',
                'data' => null,
                'occurred_at' => self::BEFORE,
                'received_at' => self::BEFORE,
                'status' => 'applied',
                'reason' => null,
                'applied_count' => null,
            ]);
        }
    }

    private static function intOrNull(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}
