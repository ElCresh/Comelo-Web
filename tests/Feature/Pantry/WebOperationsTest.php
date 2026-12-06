<?php

namespace Tests\Feature\Pantry;

use App\Domain\OpenFoodFacts\CompleteProducts;
use App\Domain\Pantry\WebOperations;
use App\Models\Household;
use App\Models\Item;
use App\Models\Operation;
use App\Models\Place;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class WebOperationsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Household $household;

    private Place $fridge;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->household = Household::factory()->withOwner($this->user)->create(['last_seq' => 3]);
        $this->fridge = Place::factory()->create(['household_id' => $this->household->id, 'name' => 'Fridge', 'type' => 'fridge', 'position' => 0]);
        $this->product = Product::factory()->create(['household_id' => $this->household->id, 'name' => 'Milk', 'barcode' => null]);
    }

    private function web(): WebOperations
    {
        return app(WebOperations::class);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{type: string, data: array<string, mixed>}
     */
    private function itemAdd(array $overrides = []): array
    {
        return ['type' => 'item.add', 'data' => $overrides + [
            'item_id' => WebOperations::newId(),
            'product_id' => $this->product->id,
            'place_id' => $this->fridge->id,
            'count' => 2,
        ]];
    }

    public function test_operations_get_uuid_ids_and_occurred_at(): void
    {
        Carbon::setTestNow('2026-12-06 10:15:30');

        $result = $this->web()->apply($this->household, $this->user, [$this->itemAdd(), $this->itemAdd()]);

        $this->assertTrue($result->ok());
        $operations = Operation::orderBy('id')->get();
        $this->assertCount(2, $operations);

        foreach ($operations as $operation) {
            $this->assertTrue(Str::isUuid($operation->id));
            $this->assertSame(strtolower($operation->id), $operation->id);
            $this->assertSame('7', $operation->id[14], 'UUID version 7');
            $this->assertSame('2026-12-06T10:15:30+00:00', $operation->occurred_at->toIso8601String());
        }

        $this->assertNotSame($operations[0]->id, $operations[1]->id);
        $this->assertEqualsCanonicalizing($operations->pluck('id')->all(), array_column($result->results, 'operation_id'));
    }

    public function test_invalid_data_is_returned_as_field_errors_and_nothing_is_applied(): void
    {
        $result = $this->web()->apply($this->household, $this->user, [
            ['type' => 'place.create', 'data' => ['place_id' => WebOperations::newId(), 'name' => 'Cellar', 'type' => 'other', 'position' => 1]],
            $this->itemAdd(['count' => 0]),
        ]);

        $this->assertFalse($result->ok());
        $this->assertFalse($result->valid());
        $this->assertSame([], $result->results);
        $this->assertArrayHasKey('data.count', $result->errors());
        $this->assertSame(['data.count'], array_keys($result->errorsOf(1)));
        $this->assertSame([], $result->errorsOf(0));
        $this->assertNull($result->firstProblem());
        $this->assertSame(0, Operation::count());
        $this->assertSame(1, Place::count());
        $this->assertSame(3, $this->household->fresh()->last_seq);
    }

    public function test_applies_through_sync_household_and_records_the_user(): void
    {
        $member = User::factory()->create();
        $this->household->members()->attach($member->id, ['role' => 'member', 'joined_at' => now()]);
        $itemId = WebOperations::newId();

        $result = $this->web()->apply($this->household, $member, [$this->itemAdd(['item_id' => $itemId, 'count' => 3])]);

        $this->assertTrue($result->ok());
        $this->assertSame('applied', $result->results[0]['status']);
        $this->assertSame(3, Item::findOrFail($itemId)->count);

        $operation = Operation::sole();
        $this->assertSame($member->id, $operation->user_id);
        $this->assertSame('item.add', $operation->type);
        $this->assertSame('applied', $operation->status);
        $this->assertSame($this->household->id, $operation->household_id);
        $this->assertSame(4, $this->household->fresh()->last_seq);
    }

    public function test_product_with_barcode_created_from_the_web_starts_completion(): void
    {
        Queue::fake();
        config(['queue.default' => 'database']);
        $productId = WebOperations::newId();

        $result = $this->web()->apply($this->household, $this->user, [
            ['type' => 'product.create', 'data' => ['product_id' => $productId, 'barcode' => '8076809513753', 'name' => null]],
        ]);

        $this->assertTrue($result->ok());
        $this->assertSame('8076809513753', Product::findOrFail($productId)->barcode);
        Queue::assertPushed(CompleteProducts::class, fn (CompleteProducts $job) => $job->householdId === $this->household->id);
    }

    public function test_second_operation_is_rejected_when_the_first_is(): void
    {
        $productId = WebOperations::newId();
        $itemId = WebOperations::newId();

        $result = $this->web()->apply($this->household, $this->user, [
            // In-store code: valid shape for the contract, rejected by the rule.
            ['type' => 'product.create', 'data' => ['product_id' => $productId, 'barcode' => '2012345678909', 'name' => 'Ham']],
            $this->itemAdd(['item_id' => $itemId, 'product_id' => $productId]),
        ]);

        $this->assertTrue($result->valid());
        $this->assertFalse($result->ok());
        $this->assertSame(['rejected', 'rejected'], array_column($result->results, 'status'));
        $this->assertSame(['invalid_barcode', 'unknown_product'], array_column($result->results, 'reason'));
        $this->assertSame('invalid_barcode', $result->firstProblem()['reason']);
        $this->assertNull(Product::find($productId));
        $this->assertNull(Item::find($itemId));
        $this->assertSame(0, Item::count());
        $this->assertSame(3, $this->household->fresh()->last_seq);
    }

    public function test_removed_member_can_no_longer_act_on_the_household(): void
    {
        $member = User::factory()->create();
        $this->household->members()->attach($member->id, ['role' => 'member', 'joined_at' => now()]);
        $this->household->members()->detach($member->id);

        try {
            $this->web()->apply($this->household, $member, [$this->itemAdd()]);
            $this->fail('A removed member must not reach the household.');
        } catch (ModelNotFoundException) {
            // Expected.
        }

        $this->assertSame(0, Operation::count());
        $this->assertSame(0, Item::count());
    }

    public function test_deleted_household_is_not_found(): void
    {
        $this->household->delete();

        $this->expectException(ModelNotFoundException::class);

        $this->web()->apply($this->household, $this->user, [$this->itemAdd()]);
    }
}
