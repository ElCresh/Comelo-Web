<?php

namespace Tests\Feature;

use App\Models\Household;
use App\Models\Item;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FillUnitsPerPackageTest extends TestCase
{
    use RefreshDatabase;

    private function product(Household $household, ?string $description, array $attributes = []): Product
    {
        return Product::factory()->create([
            'household_id' => $household->id,
            'package_description' => $description,
            'units_per_package' => null,
            'seq' => 1,
            ...$attributes,
        ]);
    }

    public function test_fills_only_null_products_whose_description_is_a_multipack_and_gives_them_a_new_seq(): void
    {
        $household = Household::factory()->create(['last_seq' => 1]);
        $multipack = $this->product($household, '4 x 125 g');
        $single = $this->product($household, '500 g');
        $noDescription = $this->product($household, null);
        $explicit = $this->product($household, '4 x 125 g', ['units_per_package' => 1]);
        $decided = $this->product($household, '6 x 55 g', ['units_per_package' => 3]);
        $other = Household::factory()->create(['last_seq' => 10]);
        $otherMultipack = $this->product($other, '2 x 100 g', ['seq' => 10]);

        $this->artisan('comelo:fill-units-per-package')
            ->expectsOutput('Filled units per package on 2 product(s).')
            ->assertSuccessful();

        $this->assertSame(4, $multipack->fresh()->units_per_package);
        $this->assertSame(2, $multipack->fresh()->seq);
        $this->assertSame(2, $otherMultipack->fresh()->units_per_package);
        $this->assertSame(11, $otherMultipack->fresh()->seq);
        $this->assertNull($single->fresh()->units_per_package);
        $this->assertNull($noDescription->fresh()->units_per_package);
        $this->assertSame(1, $explicit->fresh()->units_per_package);
        $this->assertSame(3, $decided->fresh()->units_per_package);
        foreach ([$single, $noDescription, $explicit, $decided] as $untouched) {
            $this->assertSame(1, $untouched->fresh()->seq);
        }
        $this->assertSame(2, (int) $household->fresh()->last_seq);
        $this->assertSame(11, (int) $other->fresh()->last_seq);
        $this->assertSame(0, DB::table('operations')->count());
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $household = Household::factory()->create(['last_seq' => 1]);
        $product = $this->product($household, '4 x 125 g');

        $this->artisan('comelo:fill-units-per-package')->assertSuccessful();
        $before = [$product->fresh()->seq, (int) $household->fresh()->last_seq];

        $this->artisan('comelo:fill-units-per-package')
            ->expectsOutput('Filled units per package on 0 product(s).')
            ->assertSuccessful();

        $this->assertSame($before, [$product->fresh()->seq, (int) $household->fresh()->last_seq]);
        $this->assertSame(4, $product->fresh()->units_per_package);
    }

    public function test_items_are_untouched(): void
    {
        $household = Household::factory()->create(['last_seq' => 1]);
        $product = $this->product($household, '4 x 125 g');
        $item = Item::factory()->create(['household_id' => $household->id, 'product_id' => $product->id, 'seq' => 1]);
        $before = DB::table('items')->where('id', $item->id)->first();

        $this->artisan('comelo:fill-units-per-package')->assertSuccessful();

        $this->assertEquals($before, DB::table('items')->where('id', $item->id)->first());
    }
}
