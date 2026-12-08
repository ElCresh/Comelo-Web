<?php

namespace Tests\Feature\Sync;

use App\Models\Household;
use App\Models\Item;
use App\Models\Place;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\AssertsContract;
use Tests\TestCase;

class SnapshotTest extends TestCase
{
    use AssertsContract, RefreshDatabase;

    public function test_snapshot_has_open_items_places_not_deleted_and_the_cursor(): void
    {
        $owner = User::factory()->create();
        $household = Household::factory()->withOwner($owner)->create(['last_seq' => 9]);
        $fridge = Place::factory()->for($household)->create(['name' => 'Fridge', 'type' => 'fridge', 'position' => 0]);
        $cellar = Place::factory()->for($household)->create(['name' => 'Cellar', 'position' => 1]);
        $cellar->delete();
        $yogurt = Product::factory()->for($household)->create([
            'barcode' => '4006381333931', 'name' => 'Greek yogurt', 'shape' => null, 'off_shape' => 'jar',
        ]);
        $peas = Product::factory()->for($household)->create(['name' => 'Peas', 'shape' => 'bag', 'off_shape' => 'box']);
        $plain = Product::factory()->for($household)->create(['name' => 'Rice']);
        DB::table('product_aliases')->insert([
            'household_id' => $household->id, 'old_product_id' => '20000000-0000-4000-8000-0000000000aa',
            'product_id' => $yogurt->id, 'seq' => 4,
        ]);
        $open = Item::factory()->create([
            'household_id' => $household->id, 'product_id' => $yogurt->id, 'place_id' => $fridge->id,
            'count' => 2, 'expiry_date' => '2027-05-01', 'expiry_month_only' => true,
            'created_at' => '2026-12-01 17:20:00',
        ]);
        Item::factory()->create([
            'household_id' => $household->id, 'product_id' => $peas->id, 'place_id' => $cellar->id,
            'count' => 0, 'closed_at' => now(),
        ]);

        // Another household's rows are never part of the snapshot.
        Item::factory()->create();

        Sanctum::actingAs($owner);
        $response = $this->getJson("/api/v1/households/{$household->id}/snapshot");

        $response->assertOk()
            ->assertJsonPath('cursor', 9)
            ->assertJsonPath('places', [['id' => $fridge->id, 'name' => 'Fridge', 'type' => 'fridge', 'position' => 0]])
            ->assertJsonPath('items', [[
                'id' => $open->id,
                'product_id' => $yogurt->id,
                'place_id' => $fridge->id,
                'count' => 2,
                'expiry_date' => '2027-05-01',
                'expiry_month_only' => true,
                'opened_on' => null,
                'opened_shelf_life_days' => null,
                'closed' => false,
                'counts_pieces' => false,
                'created_at' => '2026-12-01T17:20:00Z',
            ]])
            ->assertJsonPath('product_aliases', [[
                'old_product_id' => '20000000-0000-4000-8000-0000000000aa', 'product_id' => $yogurt->id,
            ]])
            ->assertJsonCount(3, 'products');
        $this->assertMatchesContract($response, 'get', '/households/{householdId}/snapshot');

        $shapes = collect($response->json('products'))->pluck('resolved_shape', 'id');
        $this->assertSame('jar', $shapes[$yogurt->id]);
        $this->assertSame('bag', $shapes[$peas->id]);
        $this->assertSame('generic', $shapes[$plain->id]);
        $this->assertArrayNotHasKey('off_shape', $response->json('products.0'));
    }

    public function test_empty_household_snapshot(): void
    {
        $owner = User::factory()->create();
        $household = Household::factory()->withOwner($owner)->create();

        Sanctum::actingAs($owner);
        $response = $this->getJson("/api/v1/households/{$household->id}/snapshot");

        $response->assertOk()->assertExactJson([
            'cursor' => 0, 'places' => [], 'products' => [], 'items' => [], 'product_aliases' => [],
        ]);
        $this->assertMatchesContract($response, 'get', '/households/{householdId}/snapshot');
    }
}
