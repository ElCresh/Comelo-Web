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
 * Rules of place.create/update/delete, product.create, item.add and the movements not covered
 * by the shared fixtures enabled so far.
 */
class OperationRulesTest extends TestCase
{
    use RefreshDatabase;

    private Household $household;

    private int $operation = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $owner = User::factory()->create();
        $this->household = Household::factory()->withOwner($owner)->create();
        Sanctum::actingAs($owner);
    }

    public function test_place_update_writes_present_fields(): void
    {
        $place = Place::factory()->for($this->household)->create(['name' => 'Fridge', 'type' => 'fridge', 'position' => 0]);

        $this->apply('place.update', ['place_id' => $place->id, 'position' => 5])->assertJsonPath('results.0.status', 'applied');

        $place->refresh();
        $this->assertSame(['Fridge', 'fridge', 5, 1], [$place->name, $place->type, $place->position, $place->seq]);
        $this->assertSame(1, $this->household->fresh()->last_seq);
    }

    public function test_place_update_of_unknown_or_deleted_place(): void
    {
        $deleted = Place::factory()->for($this->household)->create();
        $deleted->delete();
        $foreign = Place::factory()->create();

        $this->assertReason('unknown_place', $this->apply('place.update', ['place_id' => $foreign->id, 'name' => 'X']));
        $this->assertReason('place_deleted', $this->apply('place.update', ['place_id' => $deleted->id, 'name' => 'X']));
        $this->assertSame(0, $this->household->fresh()->last_seq);
    }

    public function test_place_create_with_id_of_a_deleted_place_is_id_conflict(): void
    {
        $deleted = Place::factory()->for($this->household)->create();
        $deleted->delete();

        $this->assertReason('id_conflict', $this->apply('place.create', [
            'place_id' => $deleted->id, 'name' => 'Cellar', 'type' => 'other', 'position' => 0,
        ]));
    }

    public function test_place_delete(): void
    {
        $place = Place::factory()->for($this->household)->create();
        Item::factory()->create(['household_id' => $this->household->id, 'place_id' => $place->id, 'count' => 0, 'closed_at' => now()]);

        $this->apply('place.delete', ['place_id' => $place->id])->assertJsonPath('results.0.status', 'applied');
        $this->assertSoftDeleted($place);
        $this->assertSame(1, $this->household->fresh()->last_seq);

        // Deleting again changes nothing.
        $this->apply('place.delete', ['place_id' => $place->id])
            ->assertJsonPath('results.0', ['operation_id' => $this->lastOperationId(), 'status' => 'applied']);
        $this->assertSame(1, $this->household->fresh()->last_seq);

        $this->assertReason('unknown_place', $this->apply('place.delete', ['place_id' => Place::factory()->create()->id]));
    }

    public function test_product_create_normalizes_the_barcode(): void
    {
        $this->apply('product.create', ['product_id' => '20000000-0000-4000-8000-000000000001', 'barcode' => '96385074'])
            ->assertJsonPath('results.0.status', 'applied')
            ->assertJsonPath('changes.products.0.barcode', '0000096385074')
            ->assertJsonPath('changes.products.0.name', null)
            ->assertJsonPath('changes.products.0.resolved_shape', 'generic');
        $this->assertNull(Product::find('20000000-0000-4000-8000-000000000001')->off_completed_at);
    }

    public function test_product_create_rejections(): void
    {
        $this->assertReason('invalid_barcode', $this->apply('product.create', ['product_id' => '20000000-0000-4000-8000-000000000001', 'barcode' => '2012345678901', 'name' => 'Ham']));
        $this->assertReason('invalid_barcode', $this->apply('product.create', ['product_id' => '20000000-0000-4000-8000-000000000001', 'barcode' => '12345', 'name' => 'Ham']));
        $this->assertReason('invalid_data', $this->apply('product.create', ['product_id' => '20000000-0000-4000-8000-000000000001', 'barcode' => null, 'name' => null]));

        $product = Product::factory()->for($this->household)->create();
        DB::table('product_aliases')->insert([
            'household_id' => $this->household->id, 'old_product_id' => '20000000-0000-4000-8000-0000000000aa',
            'product_id' => $product->id, 'seq' => 1,
        ]);
        $this->assertReason('id_conflict', $this->apply('product.create', ['product_id' => $product->id, 'name' => 'Ham']));
        $this->assertReason('id_conflict', $this->apply('product.create', ['product_id' => '20000000-0000-4000-8000-0000000000aa', 'name' => 'Ham']));
        $this->assertSame(1, Product::count());
    }

    public function test_item_add_rejections_in_check_order(): void
    {
        $product = Product::factory()->for($this->household)->create();
        $place = Place::factory()->for($this->household)->create();
        $foreign = Item::factory()->create();
        $add = fn (array $data) => $this->apply('item.add', $data + [
            'item_id' => '30000000-0000-4000-8000-000000000001', 'product_id' => $product->id, 'place_id' => $place->id, 'count' => 2,
        ]);

        $this->assertReason('id_conflict', $add(['item_id' => $foreign->id, 'product_id' => '20000000-0000-4000-8000-0000000000ff', 'place_id' => '10000000-0000-4000-8000-0000000000ff']));
        $this->assertReason('unknown_product', $add(['product_id' => $foreign->product_id, 'place_id' => $foreign->place_id]));
        $this->assertReason('unknown_place', $add(['place_id' => $foreign->place_id]));

        $opened = Item::factory()->create([
            'household_id' => $this->household->id, 'product_id' => $product->id, 'place_id' => $place->id, 'opened_on' => '2026-12-01',
        ]);
        $this->assertReason('item_opened', $add(['item_id' => $opened->id]));
        $this->assertSame(1, $opened->fresh()->count);

        $this->assertSame([0, 0, 0, 0], Operation::orderBy('id')->pluck('applied_count')->all());
        $this->assertSame(0, $this->household->fresh()->last_seq);
    }

    public function test_item_add_records_the_count_and_creates_the_item(): void
    {
        $product = Product::factory()->for($this->household)->create();
        $place = Place::factory()->for($this->household)->create();

        $this->apply('item.add', [
            'item_id' => '30000000-0000-4000-8000-000000000001', 'product_id' => $product->id,
            'place_id' => $place->id, 'count' => 3, 'expiry_date' => null, 'expiry_month_only' => false,
        ])->assertJsonPath('results.0.status', 'applied')
            ->assertJsonPath('changes.items.0.expiry_date', null)
            ->assertJsonPath('changes.items.0.count', 3);

        $this->assertSame(3, Operation::findOrFail($this->lastOperationId())->applied_count);
    }

    public function test_take_records_the_packages_actually_taken(): void
    {
        $product = Product::factory()->for($this->household)->create();
        $place = Place::factory()->for($this->household)->create();
        $item = fn (string $id, int $count, string $createdAt) => Item::factory()->create([
            'id' => $id, 'household_id' => $this->household->id, 'product_id' => $product->id,
            'place_id' => $place->id, 'count' => $count, 'created_at' => $createdAt,
        ]);
        $first = $item('30000000-0000-4000-8000-000000000001', 1, '2026-12-01 10:00:00');
        $second = $item('30000000-0000-4000-8000-000000000002', 3, '2026-12-02 10:00:00');

        $this->apply('item.discard', ['item_id' => $first->id, 'count' => 2])->assertJsonPath('results.0.status', 'applied');
        $this->assertSame(2, Operation::findOrFail($this->lastOperationId())->applied_count);
        $this->assertSame([0, 2], [$first->fresh()->count, $second->fresh()->count]);
        $this->assertNotNull($first->fresh()->closed_at);

        $this->apply('item.remove', ['item_id' => $first->id, 'count' => 5])
            ->assertJsonPath('results.0', ['operation_id' => $this->lastOperationId(), 'status' => 'reduced', 'reason' => 'insufficient_count']);
        $this->assertSame(2, Operation::findOrFail($this->lastOperationId())->applied_count);

        $this->assertReason('item_closed', $this->apply('item.consume', ['item_id' => $second->id, 'count' => 1]));
        $this->assertSame(0, Operation::findOrFail($this->lastOperationId())->applied_count);
        $this->assertReason('unknown_item', $this->apply('item.consume', ['item_id' => Item::factory()->create()->id, 'count' => 1]));
        $this->assertSame(['item.discard', 'item.remove', 'item.consume', 'item.consume'], Operation::orderBy('id')->pluck('type')->all());
    }

    public function test_item_open_rejections_in_check_order(): void
    {
        $product = Product::factory()->for($this->household)->create();
        $place = Place::factory()->for($this->household)->create();
        $item = fn (array $attributes) => Item::factory()->create($attributes + [
            'household_id' => $this->household->id, 'product_id' => $product->id, 'place_id' => $place->id,
        ]);
        $closedOpened = $item(['count' => 0, 'closed_at' => now(), 'opened_on' => '2026-12-01']);
        $closed = $item(['count' => 0, 'closed_at' => now(), 'expiry_date' => '2026-12-20']);
        $opened = $item(['opened_on' => '2026-12-01']);
        $plain = $item(['count' => 2]);
        $foreign = Item::factory()->create();
        $open = fn (string $itemId, string $newItemId) => $this->apply('item.open', [
            'item_id' => $itemId, 'new_item_id' => $newItemId, 'opened_on' => '2026-12-06',
        ]);
        $free = '30000000-0000-4000-8000-0000000000ff';

        $this->assertReason('unknown_item', $open($foreign->id, $free));
        // A closed opened item has no identical items; item_closed comes before id_conflict.
        $this->assertReason('item_closed', $open($closedOpened->id, $plain->id));
        $this->assertReason('item_closed', $open($closed->id, $plain->id));
        $this->assertReason('already_opened', $open($opened->id, $plain->id));
        $this->assertReason('id_conflict', $open($plain->id, $opened->id));
        $this->assertReason('id_conflict', $open($plain->id, $foreign->id));

        $this->assertSame(2, $plain->fresh()->count);
        $this->assertSame(5, Item::count());
        $this->assertSame([0, 0, 0, 0, 0, 0], Operation::orderBy('id')->pluck('applied_count')->all());
        $this->assertSame(0, $this->household->fresh()->last_seq);
    }

    public function test_item_open_takes_the_product_shelf_life_or_updates_it(): void
    {
        $product = Product::factory()->for($this->household)->create(['opened_shelf_life_days' => 4, 'seq' => 0]);
        $place = Place::factory()->for($this->household)->create();
        $origin = Item::factory()->create([
            'household_id' => $this->household->id, 'product_id' => $product->id, 'place_id' => $place->id,
            'count' => 2, 'expiry_date' => '2026-12-01', 'expiry_month_only' => true,
        ]);

        $this->apply('item.open', [
            'item_id' => $origin->id, 'new_item_id' => '30000000-0000-4000-8000-000000000011', 'opened_on' => '2026-12-06',
        ])->assertJsonPath('results.0.status', 'applied');

        $this->assertSame(1, Operation::findOrFail($this->lastOperationId())->applied_count);
        $first = Item::findOrFail('30000000-0000-4000-8000-000000000011');
        $this->assertSame(
            [$product->id, $place->id, 1, '2026-12-01', true, '2026-12-06', 4, null],
            [$first->product_id, $first->place_id, $first->count, $first->expiry_date, $first->expiry_month_only, $first->opened_on, $first->opened_shelf_life_days, $first->closed_at],
        );
        $this->assertSame([1, 1], [$origin->fresh()->count, $origin->fresh()->seq]);
        $this->assertSame(0, $product->fresh()->seq);

        $this->apply('item.open', [
            'item_id' => $origin->id, 'new_item_id' => '30000000-0000-4000-8000-000000000012', 'opened_on' => '2026-12-06',
            'opened_shelf_life_days' => 2,
        ])->assertJsonPath('results.0.status', 'applied');

        $this->assertSame(2, Item::findOrFail('30000000-0000-4000-8000-000000000012')->opened_shelf_life_days);
        $this->assertSame([2, 5], [$product->fresh()->opened_shelf_life_days, $product->fresh()->seq]);
        $this->assertSame(0, $origin->fresh()->count);
        $this->assertNotNull($origin->fresh()->closed_at);
        $this->assertSame(5, $this->household->fresh()->last_seq);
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

    private function assertReason(string $reason, TestResponse $response): void
    {
        $response->assertJsonPath('results.0', ['operation_id' => $this->lastOperationId(), 'status' => 'rejected', 'reason' => $reason]);
    }
}
