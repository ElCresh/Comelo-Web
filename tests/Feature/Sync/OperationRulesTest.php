<?php

namespace Tests\Feature\Sync;

use App\Domain\Sync\ItemGroup;
use App\Models\Household;
use App\Models\Item;
use App\Models\Operation;
use App\Models\Place;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Rules of every operation type beyond what the shared fixtures cover: check order, packages
 * recorded, fields written and seq consumed.
 */
class OperationRulesTest extends TestCase
{
    use RefreshDatabase;

    private Household $household;

    private int $operation = 0;

    protected function setUp(): void
    {
        parent::setUp();

        // Products with a barcode start the Open Food Facts completion after the response.
        Http::fake(['world.openfoodfacts.org/*' => Http::response('', 404)]);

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

    public function test_item_move_rejections_in_check_order(): void
    {
        $product = Product::factory()->for($this->household)->create();
        $other = Product::factory()->for($this->household)->create();
        $fridge = Place::factory()->for($this->household)->create();
        $freezer = Place::factory()->for($this->household)->create();
        $pantry = Place::factory()->for($this->household)->create();
        $deleted = Place::factory()->for($this->household)->create(['deleted_at' => now()]);
        $item = fn (array $attributes) => Item::factory()->create($attributes + [
            'household_id' => $this->household->id, 'product_id' => $product->id, 'place_id' => $fridge->id,
        ]);
        $closed = $item(['count' => 0, 'closed_at' => now(), 'expiry_date' => '2026-12-20']);
        $plain = $item(['count' => 2]);
        $opened = $item(['opened_on' => '2026-12-01']);
        $otherExpiry = $item(['place_id' => $freezer->id, 'expiry_date' => '2026-12-31']);
        $otherProduct = $item(['place_id' => $freezer->id, 'product_id' => $other->id]);
        $openedTarget = $item(['place_id' => $freezer->id, 'opened_on' => '2026-12-01']);
        $identical = $item(['place_id' => $freezer->id]);
        $elsewhere = $item(['place_id' => $pantry->id]);
        $foreign = Item::factory()->create();
        $free = '30000000-0000-4000-8000-0000000000ff';
        $move = fn (string $itemId, string $placeId, string $targetId) => $this->apply('item.move', [
            'item_id' => $itemId, 'count' => 1, 'place_id' => $placeId, 'target_item_id' => $targetId,
        ]);

        $this->assertReason('unknown_item', $move($foreign->id, $freezer->id, $free));
        $this->assertReason('item_closed', $move($closed->id, $deleted->id, $foreign->id));
        $this->assertReason('place_deleted', $move($plain->id, $deleted->id, $foreign->id));
        $this->assertReason('unknown_place', $move($plain->id, $foreign->place_id, $foreign->id));
        $this->assertReason('same_place', $move($plain->id, $fridge->id, $foreign->id));
        $this->assertReason('target_mismatch', $move($plain->id, $freezer->id, $otherExpiry->id));
        $this->assertReason('target_mismatch', $move($plain->id, $freezer->id, $otherProduct->id));
        $this->assertReason('target_mismatch', $move($plain->id, $freezer->id, $openedTarget->id));
        // Identical to the source, but not in the destination.
        $this->assertReason('target_mismatch', $move($plain->id, $freezer->id, $elsewhere->id));
        // An opened source never matches an existing target.
        $this->assertReason('target_mismatch', $move($opened->id, $freezer->id, $identical->id));
        $this->assertReason('id_conflict', $move($plain->id, $freezer->id, $foreign->id));

        $this->assertSame(2, $plain->fresh()->count);
        $this->assertSame([1, 1], [$identical->fresh()->count, $elsewhere->fresh()->count]);
        $this->assertSame(9, Item::count());
        $this->assertSame(array_fill(0, 11, 0), Operation::orderBy('id')->pluck('applied_count')->all());
        $this->assertSame(0, $this->household->fresh()->last_seq);
    }

    public function test_item_move_into_a_closed_target_reopens_it(): void
    {
        $product = Product::factory()->for($this->household)->create();
        $fridge = Place::factory()->for($this->household)->create();
        $freezer = Place::factory()->for($this->household)->create();
        $source = Item::factory()->create([
            'household_id' => $this->household->id, 'product_id' => $product->id, 'place_id' => $fridge->id,
            'count' => 3, 'expiry_date' => '2026-12-01', 'expiry_month_only' => true,
        ]);
        $target = Item::factory()->create([
            'household_id' => $this->household->id, 'product_id' => $product->id, 'place_id' => $freezer->id,
            'count' => 0, 'closed_at' => now(), 'expiry_date' => '2026-12-01', 'expiry_month_only' => true,
            'created_at' => '2026-11-01 00:00:00',
        ]);

        $this->apply('item.move', [
            'item_id' => $source->id, 'count' => 2, 'place_id' => $freezer->id, 'target_item_id' => $target->id,
        ])->assertJsonPath('results.0.status', 'applied');

        $this->assertSame([1, null], [$source->fresh()->count, $source->fresh()->closed_at]);
        $this->assertSame([2, null], [$target->fresh()->count, $target->fresh()->closed_at]);
        $this->assertSame('2026-11-01 00:00:00', $target->fresh()->created_at->format('Y-m-d H:i:s'));
        $this->assertSame(2, Operation::findOrFail($this->lastOperationId())->applied_count);
        $this->assertSame(2, $this->household->fresh()->last_seq);
    }

    /**
     * Two identical groups: two items in the fridge (2 + 3) and two in the freezer (4 + 1).
     *
     * @return array{0: Item, 1: Item, 2: Item, 3: Item, 4: Place}
     */
    private function identicalGroupsInTwoPlaces(): array
    {
        $product = Product::factory()->for($this->household)->create();
        $fridge = Place::factory()->for($this->household)->create();
        $freezer = Place::factory()->for($this->household)->create();
        $item = fn (string $id, Place $place, int $count, string $createdAt) => Item::factory()->create([
            'id' => $id, 'household_id' => $this->household->id, 'product_id' => $product->id, 'place_id' => $place->id,
            'count' => $count, 'expiry_date' => '2027-03-01', 'expiry_month_only' => false, 'created_at' => $createdAt,
        ]);

        return [
            $item('30000000-0000-4000-8000-000000000031', $fridge, 2, '2026-11-01 10:00:00'),
            $item('30000000-0000-4000-8000-000000000032', $fridge, 3, '2026-11-02 10:00:00'),
            $item('30000000-0000-4000-8000-000000000033', $freezer, 4, '2026-10-01 10:00:00'),
            $item('30000000-0000-4000-8000-000000000034', $freezer, 1, '2026-10-02 10:00:00'),
            $freezer,
        ];
    }

    public function test_item_move_of_part_of_a_group_into_an_identical_group_adds_to_its_target(): void
    {
        [$first, $second, $target, $other, $freezer] = $this->identicalGroupsInTwoPlaces();

        $this->apply('item.move', [
            'item_id' => $first->id, 'count' => 3, 'place_id' => $freezer->id, 'target_item_id' => $target->id,
        ])->assertJsonPath('results.0.status', 'applied');

        // 2 from the named item, then 1 from the next item of its group.
        $this->assertSame([0, 2, 7, 1], [$first->fresh()->count, $second->fresh()->count, $target->fresh()->count, $other->fresh()->count]);
        $this->assertNotNull($first->fresh()->closed_at);
        $this->assertSame(3, Operation::findOrFail($this->lastOperationId())->applied_count);

        // No new item: the freezer still has one group, now of 8 packages; the fridge one has 2 left.
        $this->assertSame(4, Item::count());
        $this->assertSame(8, app(ItemGroup::class)->available($this->household, $target->fresh()));
        $this->assertSame(2, app(ItemGroup::class)->available($this->household, $second->fresh()));
        $this->assertSame(
            [$target->id, $other->id],
            Item::where('place_id', $freezer->id)->whereNull('closed_at')->orderBy('created_at')->pluck('id')->all(),
        );
    }

    public function test_item_move_with_a_new_target_next_to_an_identical_group_joins_that_group(): void
    {
        [$first, $second, $target, $other, $freezer] = $this->identicalGroupsInTwoPlaces();
        $newId = '30000000-0000-4000-8000-000000000035';

        $this->apply('item.move', [
            'item_id' => $second->id, 'count' => 4, 'place_id' => $freezer->id, 'target_item_id' => $newId,
        ])->assertJsonPath('results.0.status', 'applied');

        // 3 from the named item, then 1 from the other item of its group.
        $this->assertSame([1, 0], [$first->fresh()->count, $second->fresh()->count]);
        $this->assertSame(4, Item::findOrFail($newId)->count);

        // The new item is identical to the freezer ones: one group of 9 packages, not two groups.
        $this->assertSame(9, app(ItemGroup::class)->available($this->household, $target->fresh()));
        $this->assertEqualsCanonicalizing(
            [$target->id, $other->id, $newId],
            app(ItemGroup::class)->members($this->household, $target->fresh())->pluck('id')->all(),
        );
        $this->assertSame(1, app(ItemGroup::class)->available($this->household, $first->fresh()));
    }

    public function test_item_move_of_an_opened_item_copies_the_opening(): void
    {
        $product = Product::factory()->for($this->household)->create();
        $fridge = Place::factory()->for($this->household)->create();
        $freezer = Place::factory()->for($this->household)->create();
        $source = Item::factory()->create([
            'household_id' => $this->household->id, 'product_id' => $product->id, 'place_id' => $fridge->id,
            'expiry_date' => '2026-12-20', 'opened_on' => '2026-12-02', 'opened_shelf_life_days' => 5,
        ]);
        $this->travelTo('2026-12-06 09:00:00');

        $this->apply('item.move', [
            'item_id' => $source->id, 'count' => 2, 'place_id' => $freezer->id, 'target_item_id' => '30000000-0000-4000-8000-000000000021',
        ])->assertJsonPath('results.0', ['operation_id' => $this->lastOperationId(), 'status' => 'reduced', 'reason' => 'insufficient_count']);

        $moved = Item::findOrFail('30000000-0000-4000-8000-000000000021');
        $this->assertSame(
            [$product->id, $freezer->id, 1, '2026-12-20', false, '2026-12-02', 5, null, '2026-12-06 09:00:00'],
            [$moved->product_id, $moved->place_id, $moved->count, $moved->expiry_date, $moved->expiry_month_only, $moved->opened_on, $moved->opened_shelf_life_days, $moved->closed_at, $moved->created_at->format('Y-m-d H:i:s')],
        );
        $this->assertSame(0, $source->fresh()->count);
        $this->assertNotNull($source->fresh()->closed_at);
        $this->assertSame(1, Operation::findOrFail($this->lastOperationId())->applied_count);
    }

    public function test_item_split_checks_the_item_constraint_for_opened_items(): void
    {
        $opened = Item::factory()->create([
            'household_id' => $this->household->id, 'count' => 1, 'opened_on' => '2026-12-05', 'opened_shelf_life_days' => 3,
        ]);
        $newId = '30000000-0000-4000-8000-0000000000aa';

        $this->apply('item.split', ['item_id' => $opened->id, 'units_per_package' => 4, 'new_item_id' => $newId])
            ->assertJsonPath('results.0.status', 'applied');

        // An opened item is still one piece; the other pieces are a new unopened item.
        $opened->refresh();
        $this->assertSame([1, true], [$opened->count, $opened->counts_pieces]);
        $this->assertNotNull($opened->opened_on);

        $rest = Item::findOrFail($newId);
        $this->assertSame([3, true, null], [$rest->count, $rest->counts_pieces, $rest->opened_on]);
        $this->assertSame(
            [$opened->product_id, $opened->place_id],
            [$rest->product_id, $rest->place_id],
        );
        $this->assertSame(4, Operation::findOrFail($this->lastOperationId())->applied_count);

        // The constraint holds for every item: opened implies a count of 1.
        $this->assertSame(0, Item::whereNotNull('opened_on')->where('count', '!=', 1)->count());
    }

    public function test_item_split_of_an_unopened_item_multiplies_the_count(): void
    {
        $item = Item::factory()->create(['household_id' => $this->household->id, 'count' => 3]);

        $this->apply('item.split', ['item_id' => $item->id, 'units_per_package' => 4, 'new_item_id' => '30000000-0000-4000-8000-0000000000ab'])
            ->assertJsonPath('results.0.status', 'applied');

        $item->refresh();
        $this->assertSame([12, true], [$item->count, $item->counts_pieces]);
        $this->assertSame(12, Operation::findOrFail($this->lastOperationId())->applied_count);
        $this->assertSame(0, Item::whereKey('30000000-0000-4000-8000-0000000000ab')->count());
    }

    public function test_product_units_per_package_is_kept_when_an_update_does_not_send_it(): void
    {
        $product = Product::factory()->create(['household_id' => $this->household->id, 'units_per_package' => 6]);

        $this->apply('product.update', ['product_id' => $product->id, 'brand' => 'Acme'])->assertJsonPath('results.0.status', 'applied');
        $this->assertSame(6, $product->refresh()->units_per_package);

        $this->assertReason('invalid_data', $this->apply('product.update', ['product_id' => $product->id, 'units_per_package' => 100]));
        $this->assertReason('invalid_data', $this->apply('product.update', ['product_id' => $product->id, 'units_per_package' => 0]));
        $this->assertSame(6, $product->refresh()->units_per_package);
    }

    public function test_item_update_rejections_apply_no_field(): void
    {
        $product = Product::factory()->for($this->household)->create();
        $place = Place::factory()->for($this->household)->create();
        $closed = Item::factory()->create([
            'household_id' => $this->household->id, 'product_id' => $product->id, 'place_id' => $place->id,
            'count' => 0, 'closed_at' => now(), 'opened_on' => '2026-12-01',
        ]);
        $plain = Item::factory()->create([
            'household_id' => $this->household->id, 'product_id' => $product->id, 'place_id' => $place->id, 'expiry_date' => '2026-12-20',
        ]);
        $opened = Item::factory()->create([
            'household_id' => $this->household->id, 'product_id' => $product->id, 'place_id' => $place->id,
            'expiry_date' => '2026-12-20', 'opened_on' => '2026-12-01', 'opened_shelf_life_days' => 3,
        ]);
        $update = fn (string $itemId, array $data) => $this->apply('item.update', ['item_id' => $itemId] + $data);
        $expiry = ['expiry_date' => '2027-01-15', 'expiry_month_only' => false];

        $this->assertReason('unknown_item', $update(Item::factory()->create()->id, $expiry));
        $this->assertReason('item_closed', $update($closed->id, $expiry));
        $this->assertReason('not_opened', $update($plain->id, $expiry + ['opened_shelf_life_days' => 4]));
        // not_opened comes before opened_on_required.
        $this->assertReason('not_opened', $update($plain->id, $expiry + ['opened_on' => null]));
        $this->assertReason('opened_on_required', $update($opened->id, $expiry + ['opened_on' => null]));

        $this->assertSame('2026-12-20', $plain->fresh()->expiry_date);
        $this->assertSame(['2026-12-20', '2026-12-01', 3], [$opened->fresh()->expiry_date, $opened->fresh()->opened_on, $opened->fresh()->opened_shelf_life_days]);
        $this->assertSame(array_fill(0, 5, null), Operation::orderBy('id')->pluck('applied_count')->all());
        $this->assertSame(0, $this->household->fresh()->last_seq);
    }

    public function test_item_update_writes_present_fields(): void
    {
        $product = Product::factory()->for($this->household)->create();
        $place = Place::factory()->for($this->household)->create();
        $opened = Item::factory()->create([
            'household_id' => $this->household->id, 'product_id' => $product->id, 'place_id' => $place->id,
            'expiry_date' => '2026-12-20', 'opened_on' => '2026-12-01', 'opened_shelf_life_days' => 3, 'seq' => 0,
        ]);

        $this->apply('item.update', ['item_id' => $opened->id])->assertJsonPath('results.0.status', 'applied');
        $this->assertSame([0, 0], [$opened->fresh()->seq, $this->household->fresh()->last_seq]);

        $this->apply('item.update', ['item_id' => $opened->id, 'expiry_date' => '2027-03-17', 'expiry_month_only' => true])
            ->assertJsonPath('results.0.status', 'applied');
        $this->assertSame(['2027-03-01', true, '2026-12-01', 3], [$opened->fresh()->expiry_date, $opened->fresh()->expiry_month_only, $opened->fresh()->opened_on, $opened->fresh()->opened_shelf_life_days]);

        $this->apply('item.update', ['item_id' => $opened->id, 'expiry_date' => null, 'expiry_month_only' => false, 'opened_on' => '2026-12-03', 'opened_shelf_life_days' => null])
            ->assertJsonPath('results.0.status', 'applied');
        $fresh = $opened->fresh();
        $this->assertSame([null, false, '2026-12-03', null, 1], [$fresh->expiry_date, $fresh->expiry_month_only, $fresh->opened_on, $fresh->opened_shelf_life_days, $fresh->count]);
        $this->assertSame(2, $this->household->fresh()->last_seq);
        $this->assertNull(Operation::findOrFail($this->lastOperationId())->applied_count);
    }

    public function test_product_update_rejections_apply_no_field(): void
    {
        $product = Product::factory()->for($this->household)->create(['barcode' => '4006381333931', 'name' => 'Milk', 'brand' => 'Dairy']);
        Product::factory()->for($this->household)->create(['barcode' => '0000096385074', 'name' => 'Ham']);
        $nameless = Product::factory()->for($this->household)->create(['barcode' => '5901234123457', 'name' => null]);
        $foreign = Product::factory()->create(['barcode' => '9780201379624']);
        $update = fn (string $productId, array $data) => $this->apply('product.update', ['product_id' => $productId] + $data);

        $this->assertReason('unknown_product', $update($foreign->id, ['brand' => 'X']));
        $this->assertReason('invalid_barcode', $update($product->id, ['brand' => 'X', 'barcode' => '12345']));
        $this->assertReason('invalid_barcode', $update($product->id, ['brand' => 'X', 'barcode' => '2012345678901']));
        // Normalized before the comparison: EAN-8 96385074 is 0000096385074.
        $this->assertReason('barcode_in_use', $update($product->id, ['brand' => 'X', 'barcode' => '96385074']));
        $this->assertReason('invalid_data', $update($product->id, ['brand' => 'X', 'barcode' => null, 'name' => null]));
        $this->assertReason('invalid_data', $update($nameless->id, ['brand' => 'X', 'barcode' => null]));

        $fresh = $product->fresh();
        $this->assertSame(['4006381333931', 'Milk', 'Dairy'], [$fresh->barcode, $fresh->name, $fresh->brand]);
        $this->assertSame('5901234123457', $nameless->fresh()->barcode);
        $this->assertSame(array_fill(0, 6, null), Operation::orderBy('id')->pluck('applied_count')->all());
        $this->assertSame(0, $this->household->fresh()->last_seq);
    }

    public function test_product_update_writes_present_fields_and_resets_completion_on_a_new_barcode(): void
    {
        $product = Product::factory()->for($this->household)->create([
            'barcode' => '4006381333931', 'name' => 'Milk', 'brand' => 'Dairy', 'shape' => null, 'off_shape' => 'bottle',
            'off_completed_at' => '2026-12-01 10:00:00', 'off_values' => ['locale' => 'it', 'name' => 'Milk'], 'seq' => 0,
        ]);

        // The same barcode is not a change and not in use.
        $this->apply('product.update', ['product_id' => $product->id, 'barcode' => '4006381333931', 'brand' => null, 'shape' => 'jar'])
            ->assertJsonPath('results.0.status', 'applied')
            ->assertJsonPath('changes.products.0.resolved_shape', 'jar');
        $fresh = $product->fresh();
        $this->assertSame([null, 'jar', 'bottle', 'Milk'], [$fresh->brand, $fresh->shape, $fresh->off_shape, $fresh->name]);
        $this->assertNotNull($fresh->off_completed_at);
        $this->assertSameJsonObject(['locale' => 'it', 'name' => 'Milk'], $fresh->off_values);
        $this->assertSame(1, $fresh->seq);

        $this->apply('product.update', ['product_id' => $product->id, 'barcode' => '96385074', 'typical_shelf_life_days' => 7])
            ->assertJsonPath('results.0.status', 'applied');
        $fresh = $product->fresh();
        $this->assertSame(['0000096385074', 7, 'bottle'], [$fresh->barcode, $fresh->typical_shelf_life_days, $fresh->off_shape]);
        $this->assertNull($fresh->off_completed_at);
        $this->assertNull($fresh->off_values);

        // A barcode can be cleared while the name stays.
        $this->apply('product.update', ['product_id' => $product->id, 'barcode' => null])->assertJsonPath('results.0.status', 'applied');
        $this->assertNull($product->fresh()->barcode);
        $this->assertNull(Operation::findOrFail($this->lastOperationId())->applied_count);
        $this->assertSame(3, $this->household->fresh()->last_seq);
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
