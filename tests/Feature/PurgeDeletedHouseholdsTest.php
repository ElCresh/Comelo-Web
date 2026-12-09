<?php

namespace Tests\Feature;

use App\Console\Commands\PurgeDeletedHouseholds;
use App\Models\Household;
use App\Models\Item;
use App\Models\Place;
use App\Models\Product;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\TestCase;

class PurgeDeletedHouseholdsTest extends TestCase
{
    use RefreshDatabase;

    private const TABLES = ['items', 'products', 'places', 'product_aliases', 'operations', 'household_invitations', 'household_members'];

    protected function tearDown(): void
    {
        try {
            PurgeDeletedHouseholds::$batchSize = PurgeDeletedHouseholds::BATCH_SIZE;
        } finally {
            parent::tearDown();
        }
    }

    /** A household holding one row of every kind, optionally soft-deleted. */
    private function seedHousehold(?\DateTimeInterface $deletedAt): Household
    {
        $owner = User::factory()->create();
        $household = Household::factory()->withOwner($owner)->create();
        $household->members()->attach(User::factory()->create()->id, ['role' => 'member', 'joined_at' => now()]);

        $place = Place::factory()->create(['household_id' => $household->id]);
        $product = Product::factory()->create(['household_id' => $household->id]);
        $other = Product::factory()->create(['household_id' => $household->id]);
        Item::factory()->create(['household_id' => $household->id, 'product_id' => $product->id, 'place_id' => $place->id]);

        DB::table('product_aliases')->insert([
            'household_id' => $household->id, 'old_product_id' => (string) Str::uuid(),
            'product_id' => $other->id, 'seq' => 1, 'created_at' => now(),
        ]);
        DB::table('operations')->insert([
            'id' => (string) Str::uuid(), 'household_id' => $household->id, 'user_id' => $owner->id,
            'type' => 'add_item', 'data' => '{}', 'occurred_at' => now(), 'received_at' => now(), 'status' => 'applied',
        ]);
        DB::table('household_invitations')->insert([
            'id' => (string) Str::uuid(), 'household_id' => $household->id, 'token_hash' => hash('sha256', Str::random()),
            'created_by' => $owner->id, 'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        if ($deletedAt) {
            $household->forceFill(['deleted_at' => $deletedAt])->save();
        }

        return $household;
    }

    private function rowsOf(Household $household): array
    {
        $counts = ['households' => Household::withTrashed()->whereKey($household->id)->count()];
        foreach (self::TABLES as $table) {
            $counts[$table] = DB::table($table)->where('household_id', $household->id)->count();
        }

        return $counts;
    }

    public function test_purges_households_deleted_more_than_30_days_ago(): void
    {
        $old = $this->seedHousehold(now()->subDays(31));
        $recent = $this->seedHousehold(now()->subDays(29));
        $live = $this->seedHousehold(null);
        $users = User::count();
        $recentBefore = $this->rowsOf($recent);
        $liveBefore = $this->rowsOf($live);

        $this->assertSame(2, $recentBefore['household_members']);
        $this->assertSame(1, $recentBefore['items']);

        $this->artisan('comelo:purge-deleted-households')
            ->expectsOutput('Purged 1 deleted household(s).')
            ->assertSuccessful();

        $this->assertSame(array_fill_keys(array_keys($this->rowsOf($old)), 0), $this->rowsOf($old));
        $this->assertSame($recentBefore, $this->rowsOf($recent));
        $this->assertSame($liveBefore, $this->rowsOf($live));
        $this->assertSame($users, User::count());
    }

    public function test_purges_nothing_when_no_household_is_due(): void
    {
        $this->seedHousehold(now()->subDays(1));

        $this->artisan('comelo:purge-deleted-households')->expectsOutput('Purged 0 deleted household(s).')->assertSuccessful();
    }

    public function test_a_failing_household_does_not_stop_the_others(): void
    {
        $failing = $this->seedHousehold(now()->subDays(31));
        $other = $this->seedHousehold(now()->subDays(32));
        Household::forceDeleting(function (Household $household) use ($failing) {
            if ($household->is($failing)) {
                throw new \RuntimeException('Disk full.');
            }
        });
        Log::spy();

        $this->artisan('comelo:purge-deleted-households')
            ->expectsOutputToContain("Could not purge household {$failing->id}: Disk full.")
            ->expectsOutput('Purged 1 deleted household(s), 1 failed.')
            ->assertFailed();

        // The child rows go in their own transactions; only the household row is left for the next run.
        $this->assertSame(['households' => 1] + array_fill_keys(self::TABLES, 0), $this->rowsOf($failing));
        $this->assertSame(0, $this->rowsOf($other)['households']);
        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context) => $context['household_id'] === $failing->id);
    }

    public function test_uses_batches_of_1000_rows_by_default(): void
    {
        $this->assertSame(1000, PurgeDeletedHouseholds::BATCH_SIZE);
        $this->assertSame(1000, PurgeDeletedHouseholds::$batchSize);
    }

    /** Adds $count more items, places, products, members and operations to the household. */
    private function addRows(Household $household, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $place = Place::factory()->create(['household_id' => $household->id]);
            $product = Product::factory()->create(['household_id' => $household->id]);
            Item::factory()->create(['household_id' => $household->id, 'product_id' => $product->id, 'place_id' => $place->id]);
            $household->members()->attach(User::factory()->create()->id, ['role' => 'member', 'joined_at' => now()]);
            DB::table('product_aliases')->insert([
                'household_id' => $household->id, 'old_product_id' => (string) Str::uuid(),
                'product_id' => $product->id, 'seq' => $i + 2, 'created_at' => now(),
            ]);
            DB::table('operations')->insert([
                'id' => (string) Str::uuid(), 'household_id' => $household->id, 'user_id' => null,
                'type' => 'add_item', 'data' => '{}', 'occurred_at' => now(), 'received_at' => now(), 'status' => 'applied',
            ]);
        }
    }

    /** Counts the delete statements run against each table. */
    private function countDeletes(): \ArrayObject
    {
        $deletes = new \ArrayObject;
        DB::listen(function ($query) use ($deletes) {
            if (preg_match('/^delete from ["`]?(\w+)["`]?/i', $query->sql, $match)) {
                $deletes[$match[1]] = ($deletes[$match[1]] ?? 0) + 1;
            }
        });

        return $deletes;
    }

    public function test_purges_a_household_larger_than_one_batch(): void
    {
        PurgeDeletedHouseholds::$batchSize = 2;
        $old = $this->seedHousehold(now()->subDays(31));
        $this->addRows($old, 4);
        $recent = $this->seedHousehold(now()->subDays(29));
        $live = $this->seedHousehold(null);
        $recentBefore = $this->rowsOf($recent);
        $liveBefore = $this->rowsOf($live);

        $this->assertSame(5, $this->rowsOf($old)['items']);
        $this->assertSame(6, $this->rowsOf($old)['household_members']);
        $deletes = $this->countDeletes();

        $this->artisan('comelo:purge-deleted-households')
            ->expectsOutput('Purged 1 deleted household(s).')
            ->assertSuccessful();

        $this->assertSame(array_fill_keys(array_keys($this->rowsOf($old)), 0), $this->rowsOf($old));
        $this->assertSame($recentBefore, $this->rowsOf($recent));
        $this->assertSame($liveBefore, $this->rowsOf($live));
        // 5 items, places, aliases and operations, 6 products and members: 3 statements of at most 2 rows each.
        $this->assertSame(3, $deletes['items']);
        $this->assertSame(3, $deletes['products']);
        $this->assertSame(3, $deletes['household_members']);
        $this->assertSame(1, $deletes['household_invitations']);
    }

    public function test_an_interrupted_purge_is_finished_by_the_next_run(): void
    {
        PurgeDeletedHouseholds::$batchSize = 2;
        $old = $this->seedHousehold(now()->subDays(31));
        $this->addRows($old, 4);
        $live = $this->seedHousehold(null);
        $liveBefore = $this->rowsOf($live);

        // The second batch of products fails once, as if the connection dropped half-way.
        $productDeletes = 0;
        DB::listen(function ($query) use (&$productDeletes) {
            if (preg_match('/^delete from ["`]?products["`]?/i', $query->sql) && ++$productDeletes === 2) {
                throw new \RuntimeException('Connection lost.');
            }
        });
        Log::spy();

        $this->artisan('comelo:purge-deleted-households')
            ->expectsOutputToContain("Could not purge household {$old->id}: Connection lost.")
            ->expectsOutput('Purged 0 deleted household(s), 1 failed.')
            ->assertFailed();

        $halfway = $this->rowsOf($old);
        $this->assertSame(1, $halfway['households']);
        $this->assertSame(0, $halfway['items']);
        $this->assertSame(0, $halfway['product_aliases']);
        $this->assertSame(4, $halfway['products']); // first batch of 2 committed, the failing one rolled back
        $this->assertSame(5, $halfway['places']);
        $this->assertSame(6, $halfway['household_members']);
        $this->assertTrue(Household::onlyTrashed()->whereKey($old->id)->exists());

        $this->artisan('comelo:purge-deleted-households')
            ->expectsOutput('Purged 1 deleted household(s).')
            ->assertSuccessful();

        $this->assertSame(array_fill_keys(array_keys($this->rowsOf($old)), 0), $this->rowsOf($old));
        $this->assertSame($liveBefore, $this->rowsOf($live));
    }

    public function test_the_30_day_boundary_is_exact_to_the_minute(): void
    {
        $this->freezeTime();
        $kept = $this->seedHousehold(now()->subDays(30)->addMinute());
        $purged = $this->seedHousehold(now()->subDays(30)->subMinute());
        $keptBefore = $this->rowsOf($kept);

        $this->artisan('comelo:purge-deleted-households')
            ->expectsOutput('Purged 1 deleted household(s).')
            ->assertSuccessful();

        $this->assertSame($keptBefore, $this->rowsOf($kept));
        $this->assertSame(0, $this->rowsOf($purged)['households']);
    }

    public function test_is_scheduled_daily(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains($event->command, 'comelo:purge-deleted-households'));

        $this->assertNotNull($event);
        $this->assertSame('0 0 * * *', $event->expression);
    }
}
