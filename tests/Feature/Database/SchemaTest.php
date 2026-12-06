<?php

namespace Tests\Feature\Database;

use App\Models\Household;
use App\Models\Item;
use App\Models\Place;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_settings_defaults(): void
    {
        $user = User::factory()->create()->fresh();

        $this->assertSame('en', $user->locale);
        $this->assertSame('UTC', $user->timezone);
        $this->assertSame(7, $user->showcase_threshold_days);
        $this->assertTrue($user->notifications_enabled);
        $this->assertSame('08:00', $user->notification_time);
        $this->assertSame('due_soon', $user->notification_scope);
    }

    public function test_ids_are_device_uuids(): void
    {
        $household = Household::factory()->create();
        $uuid = (string) Str::uuid();

        Place::create(['id' => $uuid, 'household_id' => $household->id, 'name' => 'Fridge', 'type' => 'fridge', 'seq' => 1]);

        $this->assertSame($uuid, Place::findOrFail($uuid)->id);
        $this->assertTrue(Str::isUuid($household->id));
    }

    public function test_barcode_is_unique_per_household(): void
    {
        $a = Household::factory()->create();
        $b = Household::factory()->create();

        Product::factory()->for($a)->create(['barcode' => '8000000000008']);
        Product::factory()->for($b)->create(['barcode' => '8000000000008']);

        $this->expectException(QueryException::class);
        Product::factory()->for($a)->create(['barcode' => '8000000000008']);
    }

    public function test_member_primary_key(): void
    {
        $user = User::factory()->create();
        $household = Household::factory()->withOwner($user)->create();

        $this->assertCount(1, $household->members);
        $this->assertCount(1, $user->households);

        $this->expectException(QueryException::class);
        DB::table('household_members')->insert([
            'household_id' => $household->id,
            'user_id' => $user->id,
            'role' => 'member',
            'joined_at' => now(),
        ]);
    }

    public function test_item_dates_are_strings_and_created_at_is_kept(): void
    {
        $item = Item::factory()->create([
            'expiry_date' => '2026-12-31',
            'created_at' => '2026-01-02 03:04:05',
        ])->fresh();

        $this->assertSame('2026-12-31', $item->expiry_date);
        $this->assertSame('2026-01-02 03:04:05', $item->created_at->format('Y-m-d H:i:s'));
        $this->assertFalse($item->expiry_month_only);
    }
}
