<?php

namespace Tests\Feature\Sync;

use App\Models\Household;
use App\Models\Item;
use App\Models\Operation;
use App\Models\Place;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Ids are global primary keys: an id to create that is already used by any entity of another
 * household is id_conflict, with no effect on either household and no seq consumed. In the
 * same household only an entity of the same kind is a conflict.
 */
class IdConflictTest extends TestCase
{
    use RefreshDatabase;

    private const FOREIGN_ALIAS = '20000000-0000-4000-8000-0000000000aa';

    private const FOREIGN_OPERATION = '40000000-0000-4000-8000-0000000000aa';

    private Household $household;

    private Household $other;

    private Place $place;

    private Place $destination;

    private Product $product;

    private Item $item;

    /**
     * Ids of every kind of entity of the other household.
     *
     * @var array<string, string>
     */
    private array $foreign;

    private int $operation = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $owner = User::factory()->create();
        $this->household = Household::factory()->withOwner($owner)->create();
        $this->place = Place::factory()->for($this->household)->create();
        $this->destination = Place::factory()->for($this->household)->create();
        $this->product = Product::factory()->for($this->household)->create();
        $this->item = Item::factory()->create([
            'household_id' => $this->household->id, 'product_id' => $this->product->id,
            'place_id' => $this->place->id, 'count' => 3,
        ]);

        $otherOwner = User::factory()->create();
        $this->other = Household::factory()->withOwner($otherOwner)->create();
        $otherItem = Item::factory()->create(['household_id' => $this->other->id]);
        DB::table('product_aliases')->insert([
            'household_id' => $this->other->id, 'old_product_id' => self::FOREIGN_ALIAS,
            'product_id' => $otherItem->product_id, 'seq' => 1,
        ]);
        DB::table('operations')->insert([
            'id' => self::FOREIGN_OPERATION, 'household_id' => $this->other->id, 'user_id' => $otherOwner->id,
            'type' => 'place.delete', 'data' => json_encode(['place_id' => $otherItem->place_id]),
            'occurred_at' => '2026-12-01 08:00:00', 'received_at' => '2026-12-01 08:00:00',
            'status' => 'rejected', 'reason' => 'place_not_empty', 'applied_count' => null,
        ]);

        $this->foreign = [
            'place' => $otherItem->place_id,
            'product' => $otherItem->product_id,
            'alias' => self::FOREIGN_ALIAS,
            'item' => $otherItem->id,
            'operation' => self::FOREIGN_OPERATION,
        ];

        Sanctum::actingAs($owner);
    }

    public function test_place_create_with_foreign_id_is_id_conflict(): void
    {
        foreach ($this->foreign as $id) {
            $this->assertConflictWithoutEffect(fn () => $this->apply('place.create', [
                'place_id' => $id, 'name' => 'Cellar', 'type' => 'pantry', 'position' => 3,
            ]));
        }
    }

    public function test_product_create_with_foreign_id_is_id_conflict(): void
    {
        foreach ($this->foreign as $id) {
            $this->assertConflictWithoutEffect(fn () => $this->apply('product.create', ['product_id' => $id, 'name' => 'Ham']));
        }
    }

    public function test_item_add_with_foreign_item_id_is_id_conflict(): void
    {
        foreach ($this->foreign as $id) {
            $this->assertConflictWithoutEffect(fn () => $this->apply('item.add', [
                'item_id' => $id, 'product_id' => $this->product->id, 'place_id' => $this->place->id, 'count' => 2,
            ]));
        }
    }

    public function test_item_open_new_item_id_foreign_is_id_conflict(): void
    {
        foreach ($this->foreign as $id) {
            $this->assertConflictWithoutEffect(fn () => $this->apply('item.open', [
                'item_id' => $this->item->id, 'new_item_id' => $id, 'opened_on' => '2026-12-06',
            ]));
        }
    }

    public function test_item_move_target_item_id_foreign_is_id_conflict(): void
    {
        foreach ($this->foreign as $id) {
            $this->assertConflictWithoutEffect(fn () => $this->apply('item.move', [
                'item_id' => $this->item->id, 'count' => 1, 'place_id' => $this->destination->id, 'target_item_id' => $id,
            ]));
        }
    }

    public function test_foreign_operation_id_is_id_conflict_and_not_recorded(): void
    {
        $before = $this->state();

        $response = $this->postJson("/api/v1/households/{$this->household->id}/sync", [
            'cursor' => 0,
            'operations' => [[
                'id' => self::FOREIGN_OPERATION,
                'type' => 'place.create',
                'occurred_at' => '2026-12-06T08:00:00Z',
                'data' => ['place_id' => '10000000-0000-4000-8000-0000000000ff', 'name' => 'Cellar', 'type' => 'pantry', 'position' => 3],
            ]],
        ])->assertOk();

        $response->assertJsonPath('results.0', ['operation_id' => self::FOREIGN_OPERATION, 'status' => 'rejected', 'reason' => 'id_conflict']);
        $this->assertSame($before, $this->state());
        $this->assertSame($this->other->id, Operation::findOrFail(self::FOREIGN_OPERATION)->household_id);
        $this->assertSame(0, Operation::where('household_id', $this->household->id)->count());
    }

    public function test_new_item_id_of_another_kind_in_the_same_household_is_not_a_conflict(): void
    {
        $this->apply('item.open', [
            'item_id' => $this->item->id, 'new_item_id' => $this->place->id, 'opened_on' => '2026-12-06',
        ])->assertJsonPath('results.0.status', 'applied');
        $this->apply('item.move', [
            'item_id' => $this->item->id, 'count' => 1, 'place_id' => $this->destination->id, 'target_item_id' => $this->product->id,
        ])->assertJsonPath('results.0.status', 'applied');

        $opened = Item::findOrFail($this->place->id);
        $moved = Item::findOrFail($this->product->id);
        $this->assertSame([$this->place->id, 1, '2026-12-06'], [$opened->place_id, $opened->count, $opened->opened_on]);
        $this->assertSame([$this->destination->id, 1, null], [$moved->place_id, $moved->count, $moved->opened_on]);
        $this->assertSame(1, $this->item->fresh()->count);
    }

    /**
     * Applies one operation and checks it is a recorded id_conflict that changed nothing.
     *
     * @param  callable(): TestResponse  $apply
     */
    private function assertConflictWithoutEffect(callable $apply): void
    {
        $before = $this->state();

        $apply()->assertJsonPath('results.0', [
            'operation_id' => $this->lastOperationId(), 'status' => 'rejected', 'reason' => 'id_conflict',
        ]);

        $this->assertSame($before, $this->state());

        $recorded = Operation::findOrFail($this->lastOperationId());
        $this->assertSame([$this->household->id, 'rejected', 'id_conflict'], [$recorded->household_id, $recorded->status, $recorded->reason]);
    }

    /**
     * Every row of both households except the operation log, and both last_seq.
     *
     * @return array<string, mixed>
     */
    private function state(): array
    {
        $rows = fn (string $table, string $key) => DB::table($table)->orderBy($key)->get()->map(fn (object $row) => (array) $row)->all();

        return [
            'places' => $rows('places', 'id'),
            'products' => $rows('products', 'id'),
            'product_aliases' => $rows('product_aliases', 'old_product_id'),
            'items' => $rows('items', 'id'),
            'last_seq' => DB::table('households')->orderBy('id')->pluck('last_seq', 'id')->all(),
            'foreign_operations' => DB::table('operations')->where('household_id', $this->other->id)->count(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function apply(string $type, array $data): TestResponse
    {
        $this->operation++;

        return $this->postJson("/api/v1/households/{$this->household->id}/sync", [
            'cursor' => 0,
            'operations' => [[
                'id' => $this->lastOperationId(),
                'type' => $type,
                'occurred_at' => '2026-12-06T08:00:00Z',
                'data' => $data,
            ]],
        ])->assertOk();
    }

    private function lastOperationId(): string
    {
        return sprintf('40000000-0000-4000-8000-%012d', $this->operation);
    }
}
