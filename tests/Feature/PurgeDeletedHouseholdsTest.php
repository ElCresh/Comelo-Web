<?php

namespace Tests\Feature;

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
        $failingBefore = $this->rowsOf($failing);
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

        $this->assertSame($failingBefore, $this->rowsOf($failing));
        $this->assertSame(0, $this->rowsOf($other)['households']);
        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context) => $context['household_id'] === $failing->id);
    }

    public function test_is_scheduled_daily(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains($event->command, 'comelo:purge-deleted-households'));

        $this->assertNotNull($event);
        $this->assertSame('0 0 * * *', $event->expression);
    }
}
