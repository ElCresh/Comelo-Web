<?php

namespace Tests\Feature\OpenFoodFacts;

use App\Domain\OpenFoodFacts\Lookup;
use App\Models\OffProduct;
use App\Models\OffProductChange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LookupTest extends TestCase
{
    use RefreshDatabase;

    private const OFF = 'world.openfoodfacts.org/api/v2/product/*';

    private const BARCODE = '8076809513753';

    private function notFound(string $fetchedAt): void
    {
        OffProduct::create(['barcode' => self::BARCODE, 'found' => false, 'data' => null, 'fetched_at' => $fetchedAt]);
    }

    public function test_an_expired_not_found_row_found_now_keeps_a_history(): void
    {
        $this->notFound(now()->subDays(2));
        Http::fake([self::OFF => Http::response(['status' => 1, 'product' => ['code' => self::BARCODE, 'product_name' => 'Joghurt', 'brands' => 'Milbona']])]);

        $product = app(Lookup::class)->find(self::BARCODE);

        $this->assertTrue($product->found);
        $this->assertSame('Milbona', $product->data['brands']);
        $this->assertTrue($product->fetched_at->isToday());
        $changes = OffProductChange::where('barcode', self::BARCODE)->get();
        $this->assertSame(['brands', 'product_name'], $changes->pluck('field')->sort()->values()->all());
        $this->assertSame(['found'], $changes->pluck('source')->unique()->values()->all());
    }

    public function test_an_expired_not_found_row_still_not_found_is_checked_again(): void
    {
        $this->notFound(now()->subDays(2));
        Http::fake([self::OFF => Http::response(['status' => 0], 404)]);

        $product = app(Lookup::class)->find(self::BARCODE);

        $this->assertFalse($product->found);
        $this->assertTrue($product->fetched_at->isToday());
        $this->assertSame(0, OffProductChange::count());
    }

    public function test_a_not_found_row_is_asked_again_only_after_a_day(): void
    {
        Http::fake([self::OFF => Http::response(['status' => 0], 404)]);
        $this->travelTo('2026-12-09 12:00:00');

        $this->notFound(now()->subDay()->addMinute());
        app(Lookup::class)->find(self::BARCODE);
        Http::assertNothingSent();

        OffProduct::whereKey(self::BARCODE)->update(['fetched_at' => now()->subDay()->subMinute()]);
        $product = app(Lookup::class)->find(self::BARCODE);
        Http::assertSentCount(1);
        $this->assertTrue($product->fetched_at->equalTo(now()));
    }

    public function test_a_new_code_is_stored_without_history(): void
    {
        Http::fake([self::OFF => Http::response(['status' => 1, 'product' => ['code' => self::BARCODE, 'product_name' => 'Joghurt']])]);

        $product = app(Lookup::class)->find(self::BARCODE);

        $this->assertTrue($product->found);
        $this->assertSame('Joghurt', $product->data['product_name']);
        $this->assertSame(0, OffProductChange::count());
    }
}
