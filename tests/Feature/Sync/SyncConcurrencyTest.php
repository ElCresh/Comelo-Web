<?php

namespace Tests\Feature\Sync;

use App\Domain\Sync\SyncHousehold;
use App\Models\Household;
use App\Models\Operation;
use App\Models\Place;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use stdClass;
use Tests\TestCase;
use Throwable;

/**
 * Two real database connections racing on the household row lock. SQLite has a single
 * writer and an in-memory database per connection, so this runs only on MySQL and
 * PostgreSQL; SyncEnvelopeTest covers the sequential case everywhere.
 *
 * The data must be committed to be visible to the second connection, so this test does not
 * wrap itself in a transaction: it migrates a fresh database, and again at the end so the
 * tests that run after it find no committed rows.
 */
#[Group('sync-concurrency')]
class SyncConcurrencyTest extends TestCase
{
    private const SECOND = 'second';

    private string $default;

    protected function setUp(): void
    {
        parent::setUp();

        $this->default = DB::getDefaultConnection();

        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('Needs a database server with row locks (MySQL or PostgreSQL).');
        }

        $this->artisan('migrate:fresh');
        $this->app[Kernel::class]->setArtisan(null);

        config(['database.connections.'.self::SECOND => config('database.connections.'.$this->default)]);

        $this->beforeApplicationDestroyed(function (): void {
            DB::setDefaultConnection($this->default);
            DB::connection(self::SECOND)->disconnect();

            // The rows were committed: leave an empty database to the tests that follow.
            $this->app[Kernel::class]->call('migrate:fresh');
            RefreshDatabaseState::$migrated = false;
        });
    }

    public function test_a_sync_waits_for_the_household_lock_held_by_another_connection(): void
    {
        $owner = User::factory()->create();
        $household = Household::factory()->withOwner($owner)->create();
        $sync = app(SyncHousehold::class);

        $first = DB::connection($this->default);
        $second = DB::connection(self::SECOND);
        $this->shortenLockWait($first);

        // The second connection holds the household row, as a sync in progress would.
        $second->beginTransaction();
        $second->table('households')->where('id', $household->id)->lockForUpdate()->first();

        // The sync must stop at the household lock, before it applies any operation.
        $started = microtime(true);
        try {
            $sync($household, $owner, 0, $this->operations());
            $this->fail('The sync did not wait for the household lock.');
        } catch (Throwable $e) {
            $this->assertInstanceOf(QueryException::class, $e, $e->getMessage());
            $this->assertTrue($this->isLockTimeout($first, $e), $e->getMessage());
            $this->assertStringContainsStringIgnoringCase('from "households"', str_replace('`', '"', $e->getSql()));
            $this->assertStringContainsStringIgnoringCase('for update', $e->getSql());
        }
        $this->assertGreaterThanOrEqual(0.9, microtime(true) - $started);
        $this->assertSame(0, Operation::count());

        // Once released, both connections apply the batch one after the other.
        $second->rollBack();

        $applied = $sync($household, $owner, 0, $this->operations());

        DB::setDefaultConnection(self::SECOND);
        $repeated = app(SyncHousehold::class)($household->fresh(), $owner, 0, $this->operations());
        DB::setDefaultConnection($this->default);

        $this->assertSame(['applied', 'applied'], array_column($applied['results'], 'status'));
        $this->assertSame(['duplicate', 'duplicate'], array_column($repeated['results'], 'status'));
        $this->assertSame(2, $repeated['cursor']);
        $this->assertSame([1, 2], Place::orderBy('seq')->pluck('seq')->all());
        $this->assertSame(2, Operation::count());
        $this->assertSame(2, $household->fresh()->last_seq);
    }

    private function shortenLockWait(Connection $connection): void
    {
        match ($connection->getDriverName()) {
            'mysql', 'mariadb' => $connection->statement('SET SESSION innodb_lock_wait_timeout = 1'),
            'pgsql' => $connection->statement("SET lock_timeout = '1s'"),
        };
    }

    private function isLockTimeout(Connection $connection, QueryException $e): bool
    {
        return match ($connection->getDriverName()) {
            // ER_LOCK_WAIT_TIMEOUT
            'mysql', 'mariadb' => ($e->errorInfo[1] ?? null) === 1205,
            // lock_not_available
            'pgsql' => $e->getCode() === '55P03',
        };
    }

    /**
     * @return list<stdClass>
     */
    private function operations(): array
    {
        return array_map(fn (int $n) => (object) [
            'id' => "40000000-0000-4000-8000-00000000000{$n}",
            'type' => 'place.create',
            'occurred_at' => '2026-12-06T08:00:00Z',
            'data' => (object) ['place_id' => "10000000-0000-4000-8000-00000000000{$n}", 'name' => 'Cellar', 'type' => 'other', 'position' => 3],
        ], [1, 2]);
    }
}
