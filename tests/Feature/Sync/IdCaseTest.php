<?php

namespace Tests\Feature\Sync;

use App\Models\Household;
use App\Models\Item;
use App\Models\Operation;
use App\Models\Place;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The contract's uuid format accepts uppercase; ids are compared in lowercase, so every engine
 * finds the same entities whatever case a device sends.
 */
class IdCaseTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Household $household;

    private Place $place;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->household = Household::factory()->withOwner($this->owner)->create();
        $this->place = Place::factory()->for($this->household)->create();
        $this->product = Product::factory()->for($this->household)->create();
        Sanctum::actingAs($this->owner);
    }

    public function test_an_uppercase_operation_id_resent_in_lowercase_is_a_duplicate(): void
    {
        $upper = '4000000A-0000-4000-8000-0000000000AB';
        $first = $this->sync([$this->placeCreate($upper, '1000000A-0000-4000-8000-0000000000CD')]);

        $first->assertOk()
            ->assertJsonPath('results.0.operation_id', $upper)
            ->assertJsonPath('results.0.status', 'applied');

        $again = $this->sync([$this->placeCreate(strtolower($upper), '1000000a-0000-4000-8000-0000000000cd')]);

        $again->assertOk()->assertJsonPath('results.0.status', 'duplicate');
        $this->assertSame(1, Operation::count());
        $this->assertNotNull(Place::find('1000000a-0000-4000-8000-0000000000cd'));
    }

    public function test_uppercase_ids_in_data_refer_to_the_same_entities(): void
    {
        $response = $this->sync([
            $this->itemAdd('40000000-0000-4000-8000-000000000001', 2, strtoupper($this->product->id), strtoupper($this->place->id)),
            $this->itemAdd('40000000-0000-4000-8000-000000000002', 3, $this->product->id, $this->place->id),
        ]);

        $response->assertOk();
        $this->assertSame(['applied', 'applied'], array_column($response->json('results'), 'status'));
        $this->assertSame(5, Item::sole()->count);
    }

    public function test_an_uppercase_household_id_finds_the_household(): void
    {
        $this->getJson('/api/v1/households/'.strtoupper($this->household->id))
            ->assertOk()->assertJsonPath('id', $this->household->id);
    }

    /**
     * @param  list<array<string, mixed>>  $operations
     */
    private function sync(array $operations): TestResponse
    {
        return $this->postJson("/api/v1/households/{$this->household->id}/sync", ['cursor' => 0, 'operations' => $operations]);
    }

    /**
     * @return array<string, mixed>
     */
    private function itemAdd(string $id, int $count, ?string $productId = null, ?string $placeId = null): array
    {
        return [
            'id' => $id,
            'type' => 'item.add',
            'occurred_at' => '2026-12-06T08:00:00Z',
            'data' => [
                'item_id' => '30000000-0000-4000-8000-000000000001',
                'product_id' => $productId ?? $this->product->id,
                'place_id' => $placeId ?? $this->place->id,
                'count' => $count,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function placeCreate(string $id, string $placeId = '10000000-0000-4000-8000-000000000001'): array
    {
        return [
            'id' => $id,
            'type' => 'place.create',
            'occurred_at' => '2026-12-06T08:00:00Z',
            'data' => ['place_id' => $placeId, 'name' => 'Cellar', 'type' => 'other', 'position' => 3],
        ];
    }
}
