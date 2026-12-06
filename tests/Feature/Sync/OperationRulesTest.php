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
 * Rules of place.create/update/delete, product.create and item.add not covered by the
 * shared fixtures enabled so far.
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
