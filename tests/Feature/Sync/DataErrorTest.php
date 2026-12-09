<?php

namespace Tests\Feature\Sync;

use App\Models\Household;
use App\Models\Item;
use App\Models\Operation;
use App\Models\Place;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PDOException;
use Tests\TestCase;

/**
 * Values the contract allows but the database cannot store reject only their operation
 * (invalid_data): the rest of the batch is applied and the device does not resend it forever.
 */
class DataErrorTest extends TestCase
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

    public function test_a_count_beyond_the_integer_column_rejects_only_its_operation(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('SQLite stores any 64-bit integer in an integer column.');
        }

        $response = $this->sync([
            $this->itemAdd('40000000-0000-4000-8000-000000000001', 3000000000),
            $this->placeCreate('40000000-0000-4000-8000-000000000002'),
        ]);

        $response->assertOk();
        $this->assertSame([
            ['operation_id' => '40000000-0000-4000-8000-000000000001', 'status' => 'rejected', 'reason' => 'invalid_data'],
            ['operation_id' => '40000000-0000-4000-8000-000000000002', 'status' => 'applied'],
        ], $response->json('results'));
        $this->assertSame(0, Item::count());
        $this->assertSame(2, Place::count());

        $rejected = Operation::find('40000000-0000-4000-8000-000000000001');
        $this->assertSame('rejected', $rejected->status);
        $this->assertSame('invalid_data', $rejected->reason);
        $this->assertSame(0, $rejected->applied_count);
    }

    public function test_an_addition_that_overflows_the_count_rejects_only_its_operation(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('SQLite stores any 64-bit integer in an integer column.');
        }

        $this->sync([$this->itemAdd('40000000-0000-4000-8000-000000000001', 2000000000)])
            ->assertOk()->assertJsonPath('results.0.status', 'applied');

        $response = $this->sync([$this->itemAdd('40000000-0000-4000-8000-000000000002', 2000000000)]);

        $response->assertOk()
            ->assertJsonPath('results.0.status', 'rejected')
            ->assertJsonPath('results.0.reason', 'invalid_data');
        $this->assertSame(2000000000, Item::sole()->count);
    }

    public function test_an_integer_beyond_64_bits_is_invalid_data_on_every_engine(): void
    {
        $body = json_encode(['cursor' => 0, 'operations' => [
            $this->placeCreate('40000000-0000-4000-8000-000000000001'),
            $this->placeCreate('40000000-0000-4000-8000-000000000002', '10000000-0000-4000-8000-000000000002'),
        ]], JSON_THROW_ON_ERROR);
        $body = str_replace('"position":3', '"position":100000000000000000000', $body, $replaced);
        $this->assertSame(2, $replaced);
        $body = preg_replace('/"position":100000000000000000000/', '"position":3', $body, 1);

        $response = $this->call('POST', "/api/v1/households/{$this->household->id}/sync", [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $body);

        $response->assertOk();
        $this->assertSame(['applied', 'rejected'], array_column($response->json('results'), 'status'));
        $this->assertSame('invalid_data', $response->json('results.1.reason'));
        $this->assertSame(2, Place::count());
    }

    public function test_a_rejected_data_error_is_logged_without_the_data(): void
    {
        // SQLite rarely raises class 22 errors, so the database error is raised by hand, with
        // the typed text in its message, SQL and bindings.
        Place::creating(function (Place $place): void {
            $driverError = new PDOException('Secret cellar is out of range');
            $driverError->errorInfo = ['22003', 1264, 'Secret cellar is out of range'];

            throw new QueryException('sqlite', 'insert into places (name) values (?)', ['Secret cellar'], $driverError);
        });
        Log::spy();

        $this->sync([$this->placeCreate('40000000-0000-4000-8000-000000000001')])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'rejected')
            ->assertJsonPath('results.0.reason', 'invalid_data');

        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context): bool {
            $this->assertSame([
                'operation_type' => 'place.create',
                'operation_id' => '40000000-0000-4000-8000-000000000001',
                'household_id' => $this->household->id,
                'sqlstate' => '22003',
            ], $context);
            $this->assertStringNotContainsString('Secret', $message.json_encode($context));

            return true;
        });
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
