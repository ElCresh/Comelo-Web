<?php

namespace Tests\Feature\Sync;

use App\Domain\Sync\IdRegistry;
use App\Domain\Sync\SyncHousehold;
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
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\AssertsContract;
use Tests\TestCase;

class SyncEnvelopeTest extends TestCase
{
    use AssertsContract, RefreshDatabase;

    private User $owner;

    private Household $household;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->household = Household::factory()->withOwner($this->owner)->create();
        Sanctum::actingAs($this->owner);
    }

    public function test_invalid_envelope_applies_nothing(): void
    {
        $operations = [$this->placeCreate('10000000-0000-4000-8000-000000000001'), $this->placeCreate('10000000-0000-4000-8000-000000000002')];
        unset($operations[1]['occurred_at']);

        $response = $this->sync(['cursor' => 0, 'operations' => $operations]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['operations.1.occurred_at']);
        $this->assertMatchesContract($response, 'post', '/households/{householdId}/sync');
        $this->assertSame(0, Operation::count());
        $this->assertSame(0, Place::count());
        $this->assertSame(0, $this->household->fresh()->last_seq);
    }

    public function test_more_than_500_operations_is_invalid(): void
    {
        $operations = [];
        for ($i = 0; $i < 501; $i++) {
            $operations[] = $this->placeCreate(sprintf('10000000-0000-4000-8000-%012d', $i));
        }

        $this->sync(['cursor' => 0, 'operations' => $operations])
            ->assertUnprocessable()->assertJsonValidationErrors(['operations']);
        $this->assertSame(0, Operation::count());
    }

    public function test_cursor_beyond_last_seq_is_invalid_cursor(): void
    {
        $this->household->forceFill(['last_seq' => 3])->save();

        $response = $this->sync(['cursor' => 4, 'operations' => [$this->placeCreate('10000000-0000-4000-8000-000000000001')]]);

        $response->assertUnprocessable()
            ->assertJsonPath('error', 'invalid_cursor')
            ->assertJsonValidationErrors(['cursor']);
        $this->assertMatchesContract($response, 'post', '/households/{householdId}/sync');
        $this->assertSame(0, Operation::count());

        $this->sync(['cursor' => 3, 'operations' => []])->assertOk()->assertJsonPath('cursor', 3);
    }

    public function test_unknown_type_in_the_middle_of_a_batch(): void
    {
        $unknown = [
            'id' => '40000000-0000-4000-8000-0000000000e1',
            'type' => 'item.eat',
            'occurred_at' => '2026-12-06T08:00:00Z',
            'data' => ['item_id' => '30000000-0000-4000-8000-000000000001'],
        ];

        $response = $this->sync(['cursor' => 0, 'operations' => [
            $this->placeCreate('10000000-0000-4000-8000-000000000001', '40000000-0000-4000-8000-000000000001'),
            $unknown,
            $this->placeCreate('10000000-0000-4000-8000-000000000002', '40000000-0000-4000-8000-000000000002'),
        ]]);

        $response->assertOk();
        $this->assertSame([
            ['operation_id' => '40000000-0000-4000-8000-000000000001', 'status' => 'applied'],
            ['operation_id' => '40000000-0000-4000-8000-0000000000e1', 'status' => 'rejected', 'reason' => 'unsupported_operation'],
            ['operation_id' => '40000000-0000-4000-8000-000000000002', 'status' => 'applied'],
        ], $response->json('results'));
        $this->assertMatchesContract($response, 'post', '/households/{householdId}/sync');

        $this->assertSame(3, Operation::where('household_id', $this->household->id)->count());
        $rejected = Operation::find('40000000-0000-4000-8000-0000000000e1');
        $this->assertSame('item.eat', $rejected->type);
        $this->assertSame('rejected', $rejected->status);
        $this->assertSame('unsupported_operation', $rejected->reason);
        $this->assertNull($rejected->applied_count);
        $this->assertSame($this->owner->id, $rejected->user_id);
        $this->assertSame(2, Place::count());
    }

    public function test_invalid_data_is_recorded(): void
    {
        $operation = $this->placeCreate('10000000-0000-4000-8000-000000000001');
        unset($operation['data']['name']);

        $response = $this->sync(['cursor' => 0, 'operations' => [$operation]]);

        $response->assertOk()->assertJsonPath('results.0', [
            'operation_id' => $operation['id'], 'status' => 'rejected', 'reason' => 'invalid_data',
        ]);
        $this->assertSame(0, Place::count());
        $recorded = Operation::findOrFail($operation['id']);
        $this->assertSame('rejected', $recorded->status);
        $this->assertSame('invalid_data', $recorded->reason);
        // MySQL stores JSON in its own key order, so compare the keys, not their order.
        $this->assertEquals($operation['data'], json_decode(json_encode($recorded->data), true));
        $this->assertSame('2026-12-06 08:00:00', $recorded->occurred_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_empty_data_is_invalid_data_and_stored_as_an_object(): void
    {
        $body = '{"cursor":0,"operations":[{"id":"40000000-0000-4000-8000-000000000001","type":"place.create","occurred_at":"2026-12-06T08:00:00Z","data":{}},'
            .'{"id":"40000000-0000-4000-8000-000000000002","type":"item.add","occurred_at":"2026-12-06T08:00:00Z"}]}';

        $response = $this->call('POST', "/api/v1/households/{$this->household->id}/sync",
            server: $this->transformHeadersToServerVars(['Accept' => 'application/json', 'Content-Type' => 'application/json']),
            content: $body);

        $response->assertOk();
        $this->assertSame(['invalid_data', 'invalid_data'], array_column($response->json('results'), 'reason'));
        $this->assertSame('{}', DB::table('operations')->where('id', '40000000-0000-4000-8000-000000000001')->value('data'));
        $this->assertNull(DB::table('operations')->where('id', '40000000-0000-4000-8000-000000000002')->value('data'));
        // A rejected movement counts no packages.
        $this->assertSame(0, Operation::find('40000000-0000-4000-8000-000000000002')->applied_count);
    }

    public function test_operation_id_used_by_another_household(): void
    {
        $other = Household::factory()->withOwner(User::factory()->create())->create();
        $operation = $this->placeCreate('10000000-0000-4000-8000-000000000001');
        DB::table('operations')->insert([
            'id' => $operation['id'], 'household_id' => $other->id, 'type' => 'place.create',
            'occurred_at' => now(), 'received_at' => now(), 'status' => 'applied',
        ]);

        $response = $this->sync(['cursor' => 0, 'operations' => [$operation]]);

        $response->assertOk()->assertJsonPath('results.0', [
            'operation_id' => $operation['id'], 'status' => 'rejected', 'reason' => 'id_conflict',
        ]);
        $this->assertSame(0, Operation::where('household_id', $this->household->id)->count());
        $this->assertSame(0, Place::count());
    }

    public function test_entity_id_used_by_another_household_is_id_conflict(): void
    {
        $other = Household::factory()->withOwner(User::factory()->create())->create();
        $product = Product::factory()->for($other)->create();

        // An id of another household conflicts whatever the kind of entity.
        $response = $this->sync(['cursor' => 0, 'operations' => [$this->placeCreate($product->id)]]);

        $response->assertOk()->assertJsonPath('results.0.reason', 'id_conflict');
        $this->assertSame(1, Operation::where('household_id', $this->household->id)->count());
    }

    public function test_duplicate_operation_is_not_applied_again(): void
    {
        $operation = $this->placeCreate('10000000-0000-4000-8000-000000000001');
        $this->sync(['cursor' => 0, 'operations' => [$operation]])->assertOk();

        $this->sync(['cursor' => 1, 'operations' => [$operation]])
            ->assertOk()
            ->assertJsonPath('results.0', ['operation_id' => $operation['id'], 'status' => 'duplicate'])
            ->assertJsonPath('cursor', 1)
            ->assertJsonPath('changes.places', []);
        $this->assertSame(1, Operation::count());
    }

    public function test_changes_contain_only_rows_after_cursor(): void
    {
        $old = Place::factory()->for($this->household)->create(['seq' => 1]);
        $gone = Place::factory()->for($this->household)->create(['seq' => 2]);
        $this->household->forceFill(['last_seq' => 2])->save();

        $response = $this->sync(['cursor' => 2, 'operations' => [
            $this->placeCreate('10000000-0000-4000-8000-000000000001', '40000000-0000-4000-8000-000000000001'),
            [
                'id' => '40000000-0000-4000-8000-000000000002',
                'type' => 'place.delete',
                'occurred_at' => '2026-12-06T08:00:00Z',
                'data' => ['place_id' => $gone->id],
            ],
        ]]);

        $response->assertOk()
            ->assertJsonPath('cursor', 4)
            ->assertJsonPath('changes.places', [[
                'id' => '10000000-0000-4000-8000-000000000001', 'name' => 'Cellar', 'type' => 'other', 'position' => 3,
            ]])
            ->assertJsonPath('changes.deleted.places', [$gone->id])
            ->assertJsonPath('changes.products', [])
            ->assertJsonPath('changes.items', [])
            ->assertJsonPath('changes.product_aliases', []);
        $this->assertMatchesContract($response, 'post', '/households/{householdId}/sync');
        $this->assertNotNull($old->fresh());
        $this->assertSoftDeleted($gone);

        // From cursor 0, every row is a change.
        $this->sync(['cursor' => 0, 'operations' => []])
            ->assertJsonCount(2, 'changes.places')
            ->assertJsonPath('changes.deleted.places', [$gone->id]);
    }

    public function test_changes_include_closed_items(): void
    {
        $item = Item::factory()->create(['household_id' => $this->household->id, 'count' => 0, 'closed_at' => now(), 'seq' => 5]);
        $this->household->forceFill(['last_seq' => 5])->save();

        $this->sync(['cursor' => 4, 'operations' => []])
            ->assertOk()
            ->assertJsonPath('changes.items.0.id', $item->id)
            ->assertJsonPath('changes.items.0.closed', true);
    }

    /**
     * Two sync requests of the same household with the same batch. The household row lock
     * serializes them; SQLite has a single writer, so here they run one after the other.
     * The group lets CI run a two-connection variant on MySQL and PostgreSQL.
     */
    #[Group('sync-concurrency')]
    public function test_concurrent_sync_requests_are_serialized(): void
    {
        $operations = [
            (object) $this->placeCreate('10000000-0000-4000-8000-000000000001', '40000000-0000-4000-8000-000000000001'),
            (object) $this->placeCreate('10000000-0000-4000-8000-000000000002', '40000000-0000-4000-8000-000000000002'),
        ];
        foreach ($operations as $operation) {
            $operation->data = (object) $operation->data;
        }

        $sync = app(SyncHousehold::class);
        $first = $sync($this->household, $this->owner, 0, $operations);
        $second = $sync($this->household, $this->owner, 0, $operations);

        $this->assertSame(['applied', 'applied'], array_column($first['results'], 'status'));
        $this->assertSame(['duplicate', 'duplicate'], array_column($second['results'], 'status'));
        $this->assertSame(2, $first['cursor']);
        $this->assertSame(2, $second['cursor']);
        $this->assertSame([1, 2], Place::orderBy('seq')->pluck('seq')->all());
        $this->assertSame(2, Operation::count());
        $this->assertSame(2, $this->household->fresh()->last_seq);
    }

    public function test_same_id_created_by_two_households_maps_to_id_conflict(): void
    {
        // Another household creates the same place id between the id check and the insert.
        $other = Household::factory()->withOwner(User::factory()->create())->create();
        $taken = Place::factory()->for($other)->create(['id' => '10000000-0000-4000-8000-000000000001']);
        $this->app->instance(IdRegistry::class, new class extends IdRegistry
        {
            public function usedElsewhere(Household $household, string $id): bool
            {
                return false;
            }
        });

        $response = $this->sync(['cursor' => 0, 'operations' => [
            $this->placeCreate('10000000-0000-4000-8000-000000000002', '40000000-0000-4000-8000-000000000001'),
            $this->placeCreate($taken->id, '40000000-0000-4000-8000-000000000002'),
            $this->placeCreate('10000000-0000-4000-8000-000000000003', '40000000-0000-4000-8000-000000000003'),
        ]]);

        $response->assertOk();
        $this->assertSame(
            [['applied', null], ['rejected', 'id_conflict'], ['applied', null]],
            array_map(fn (array $r) => [$r['status'], $r['reason'] ?? null], $response->json('results')),
        );
        $this->assertSame($other->id, $taken->fresh()->household_id);
        $this->assertSame(2, $response->json('cursor'));
        $this->assertSame([1, 2], Place::where('household_id', $this->household->id)->orderBy('seq')->pluck('seq')->all());
        $this->assertSame('rejected', Operation::find('40000000-0000-4000-8000-000000000002')->status);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function sync(array $body): TestResponse
    {
        return $this->postJson("/api/v1/households/{$this->household->id}/sync", $body);
    }

    /**
     * @return array<string, mixed>
     */
    private function placeCreate(string $placeId, string $operationId = '40000000-0000-4000-8000-000000000001'): array
    {
        return [
            'id' => $operationId,
            'type' => 'place.create',
            'occurred_at' => '2026-12-06T08:00:00Z',
            'data' => ['place_id' => $placeId, 'name' => 'Cellar', 'type' => 'other', 'position' => 3],
        ];
    }
}
