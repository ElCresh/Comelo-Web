<?php

namespace Tests\Unit\Sync;

use App\Domain\Sync\ItemGroup;
use App\Models\Household;
use App\Models\Item;
use App\Models\Place;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ItemGroupTest extends TestCase
{
    use RefreshDatabase;

    private Household $household;

    private Product $product;

    private Place $place;

    protected function setUp(): void
    {
        parent::setUp();

        $this->household = Household::factory()->create();
        $this->product = Product::factory()->create(['household_id' => $this->household->id]);
        $this->place = Place::factory()->create(['household_id' => $this->household->id]);
    }

    public function test_group_order_is_created_at_then_id(): void
    {
        $item = $this->item('30000000-0000-4000-8000-000000000009', '2026-12-03 10:00:00');
        $this->item('30000000-0000-4000-8000-000000000003', '2026-12-02 10:00:00');
        $this->item('30000000-0000-4000-8000-000000000002', '2026-12-02 10:00:00');
        $this->item('30000000-0000-4000-8000-000000000001', '2026-12-04 10:00:00');
        // Not identical: other expiry, opened, closed.
        $this->item('30000000-0000-4000-8000-000000000004', '2026-12-01 10:00:00', ['expiry_date' => '2026-12-21']);
        $this->item('30000000-0000-4000-8000-000000000005', '2026-12-01 10:00:00', ['opened_on' => '2026-12-05']);
        $this->item('30000000-0000-4000-8000-000000000006', '2026-12-01 10:00:00', ['count' => 0, 'closed_at' => '2026-12-05 10:00:00']);

        $ids = app(ItemGroup::class)->members($this->household, $item)->pluck('id')->all();

        $this->assertSame([
            '30000000-0000-4000-8000-000000000009',
            '30000000-0000-4000-8000-000000000002',
            '30000000-0000-4000-8000-000000000003',
            '30000000-0000-4000-8000-000000000001',
        ], $ids);
    }

    public function test_items_with_a_different_counts_pieces_are_not_members(): void
    {
        $packages = $this->item('30000000-0000-4000-8000-000000000001', '2026-12-01 10:00:00');
        $pieces = $this->item('30000000-0000-4000-8000-000000000002', '2026-12-01 10:00:00', ['counts_pieces' => true]);
        $morePieces = $this->item('30000000-0000-4000-8000-000000000003', '2026-12-02 10:00:00', ['counts_pieces' => true]);

        $group = app(ItemGroup::class);

        $this->assertSame([$packages->id], $group->members($this->household, $packages)->pluck('id')->all());
        $this->assertSame([$pieces->id, $morePieces->id], $group->members($this->household, $pieces)->pluck('id')->all());
    }

    public function test_opened_items_are_never_grouped(): void
    {
        $opened = $this->item('30000000-0000-4000-8000-000000000001', '2026-12-01 10:00:00', ['opened_on' => '2026-12-05']);
        $closed = $this->item('30000000-0000-4000-8000-000000000002', '2026-12-01 10:00:00');
        $this->item('30000000-0000-4000-8000-000000000003', '2026-12-02 10:00:00', ['opened_on' => '2026-12-05']);

        $group = app(ItemGroup::class);

        $this->assertSame(['30000000-0000-4000-8000-000000000001'], $group->members($this->household, $opened)->pluck('id')->all());
        $this->assertSame(['30000000-0000-4000-8000-000000000002'], $group->members($this->household, $closed)->pluck('id')->all());
    }

    public function test_take_closes_items_that_reach_zero(): void
    {
        $first = $this->item('30000000-0000-4000-8000-000000000001', '2026-12-01 10:00:00', ['count' => 2]);
        $second = $this->item('30000000-0000-4000-8000-000000000002', '2026-12-02 10:00:00', ['count' => 3]);
        $third = $this->item('30000000-0000-4000-8000-000000000003', '2026-12-03 10:00:00', ['count' => 1, 'seq' => 7]);
        $this->household->forceFill(['last_seq' => 10])->save();
        $now = CarbonImmutable::parse('2026-12-06 09:00:00');

        $taken = app(ItemGroup::class)->take($this->household, $first, 4, $now);

        $this->assertSame(4, $taken);
        $first->refresh();
        $second->refresh();
        $third->refresh();
        $this->assertSame([0, 1, 1], [$first->count, $second->count, $third->count]);
        $this->assertTrue($now->equalTo($first->closed_at));
        $this->assertNull($second->closed_at);
        $this->assertSame([11, 12, 7], [$first->seq, $second->seq, $third->seq]);
        $this->assertSame(12, $this->household->refresh()->last_seq);

        // The whole group has fewer packages than asked: everything left is taken.
        $this->assertSame(2, app(ItemGroup::class)->take($this->household, $first, 5, $now));
        $this->assertSame([0, 0], [$second->refresh()->count, $third->refresh()->count]);
        $this->assertTrue($now->equalTo($second->closed_at));
        $this->assertTrue($now->equalTo($third->closed_at));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function item(string $id, string $createdAt, array $attributes = []): Item
    {
        return Item::factory()->create([
            'id' => $id,
            'household_id' => $this->household->id,
            'product_id' => $this->product->id,
            'place_id' => $this->place->id,
            'count' => 1,
            'expiry_date' => '2026-12-20',
            'created_at' => $createdAt,
            ...$attributes,
        ]);
    }
}
