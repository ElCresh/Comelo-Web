<?php

namespace Tests\Feature\OpenFoodFacts;

use App\Domain\OpenFoodFacts\OffCorrections;
use App\Domain\OpenFoodFacts\OffValues;
use App\Models\OffProduct;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OffValuesTest extends TestCase
{
    use RefreshDatabase;

    private function off(array $data): OffProduct
    {
        return OffProduct::create(['barcode' => '8076809513753', 'found' => true, 'data' => $data, 'fetched_at' => now()]);
    }

    private function product(array $attributes = []): Product
    {
        return Product::factory()->make([
            'name' => 'Provolone', 'brand' => 'Italiamo', 'package_description' => '250 g', 'units_per_package' => null, ...$attributes,
        ]);
    }

    public function test_remembers_fields_equal_to_the_effective_values(): void
    {
        $off = $this->off(['product_name_it' => 'Provolone', 'brands' => 'Italiamo', 'quantity' => '250 g']);

        $values = OffValues::remember($this->product(), $off, ['it', 'en', 'es']);

        $this->assertSame(
            ['locale' => 'it', 'name' => 'Provolone', 'brand' => 'Italiamo', 'package_description' => '250 g', 'units_per_package' => null],
            $values,
        );
    }

    public function test_does_not_remember_fields_the_person_changed(): void
    {
        $off = $this->off(['product_name_it' => 'Provolone', 'brands' => 'LIDL', 'quantity' => '250 g']);

        $values = OffValues::remember($this->product(['brand' => 'Milbona']), $off, ['it']);

        $this->assertArrayNotHasKey('brand', $values);
        $this->assertSame('Provolone', $values['name']);
    }

    public function test_null_equals_null(): void
    {
        $off = $this->off(['product_name_it' => 'Provolone', 'quantity' => '250 g']);

        $values = OffValues::remember($this->product(['brand' => null]), $off, ['it']);

        $this->assertArrayHasKey('brand', $values);
        $this->assertNull($values['brand']);
    }

    public function test_locale_is_the_first_language_reproducing_the_name(): void
    {
        $off = $this->off(['product_name_it' => 'Provolone dolce', 'product_name_es' => 'Provolone']);

        $values = OffValues::remember($this->product(), $off, ['it', 'en', 'es']);

        $this->assertSame('es', $values['locale']);
        $this->assertSame('Provolone', $values['name']);
    }

    public function test_a_name_received_by_fallback_belongs_to_the_first_language(): void
    {
        // Completed in Italian when only the English name existed; Italian was added on OFF later.
        $off = $this->off(['product_name_it' => 'Bastoncini di pesce', 'product_name_en' => 'Fischstäbchen', 'product_name' => 'Рибни пръчици']);

        $english = OffValues::remember($this->product(['name' => 'Fischstäbchen']), $off, ['it']);
        $main = OffValues::remember($this->product(['name' => 'Рибни пръчици']), $off, ['it']);
        $chosen = OffValues::remember($this->product(['name' => 'Fischstäbchen']), $off, ['it', 'en']);

        $this->assertSame(['it', 'Fischstäbchen'], [$english['locale'], $english['name']]);
        $this->assertSame(['it', 'Рибни пръчици'], [$main['locale'], $main['name']]);
        // A member reading in English may have chosen it: then it stays English.
        $this->assertSame('en', $chosen['locale']);
    }

    public function test_duplicate_locales_are_tried_once(): void
    {
        $off = $this->off(['product_name_it' => 'Provolone']);

        $values = OffValues::remember($this->product(), $off, ['en', 'it', 'en', 'it']);

        $this->assertSame('it', $values['locale']);
    }

    public function test_name_not_reproduced_is_not_remembered(): void
    {
        $off = $this->off(['product_name_it' => 'Provolone dolce', 'brands' => 'Italiamo']);

        $values = OffValues::remember($this->product(['name' => 'Il mio formaggio']), $off, ['it', 'en']);

        $this->assertArrayNotHasKey('name', $values);
        $this->assertSame('it', $values['locale']);
        $this->assertSame('Italiamo', $values['brand']);
    }

    public function test_uses_admin_corrections(): void
    {
        $off = $this->off(['product_name_it' => 'Provolone', 'brands' => 'LIDL', 'quantity' => '250 g']);
        (new OffCorrections)->correct($off, 'brands', 'Milbona', User::factory()->create());

        $values = OffValues::remember($this->product(['brand' => 'Milbona']), $off->fresh(), ['it']);

        $this->assertSame('Milbona', $values['brand']);
    }

    public function test_multipack_units_are_remembered(): void
    {
        $off = $this->off(['product_name_it' => 'Yogurt', 'quantity' => '4 x 125 g']);

        $values = OffValues::remember($this->product(['name' => 'Yogurt', 'brand' => null, 'package_description' => '4 x 125 g', 'units_per_package' => 4]), $off, ['it']);
        $changed = OffValues::remember($this->product(['name' => 'Yogurt', 'brand' => null, 'package_description' => '4 x 125 g', 'units_per_package' => 1]), $off, ['it']);

        $this->assertSame(4, $values['units_per_package']);
        $this->assertArrayNotHasKey('units_per_package', $changed);
    }

    public function test_values_received_before_a_correction_are_remembered_as_the_raw_ones(): void
    {
        $off = $this->off(['product_name_it' => 'Provolone', 'brands' => 'LIDL', 'quantity' => '250 g']);
        $admin = User::factory()->create();
        (new OffCorrections)->correct($off, 'brands', 'Milbona', $admin);
        (new OffCorrections)->correct($off, 'product_name_it', 'Provolone dolce', $admin);
        (new OffCorrections)->correct($off, 'quantity', '4 x 62,5 g', $admin);

        $values = OffValues::remember($this->product(['brand' => 'LIDL']), $off->fresh(), ['it']);

        $this->assertSame(
            ['locale' => 'it', 'name' => 'Provolone', 'brand' => 'LIDL', 'package_description' => '250 g', 'units_per_package' => null],
            $values,
        );
    }

    public function test_a_raw_value_is_compared_with_the_same_truncation(): void
    {
        $long = str_repeat('b', 120);
        $off = $this->off(['product_name_it' => 'Provolone', 'brands' => $long, 'quantity' => '250 g']);
        (new OffCorrections)->correct($off, 'brands', 'Milbona', User::factory()->create());

        $values = OffValues::remember($this->product(['brand' => str_repeat('b', 100)]), $off->fresh(), ['it']);

        $this->assertSame(str_repeat('b', 100), $values['brand']);
    }

    public function test_units_are_remembered_only_with_the_package_description(): void
    {
        $off = $this->off(['product_name_it' => 'Yogurt', 'quantity' => '500 g']);

        $values = OffValues::remember($this->product(['name' => 'Yogurt', 'brand' => null, 'package_description' => '1 kg', 'units_per_package' => null]), $off, ['it']);

        $this->assertArrayNotHasKey('package_description', $values);
        $this->assertArrayNotHasKey('units_per_package', $values);
    }

    public function test_a_product_not_found_has_nothing_to_remember(): void
    {
        $off = OffProduct::create(['barcode' => '8076809513753', 'found' => false, 'data' => null, 'fetched_at' => now()]);

        $this->assertNull(OffValues::remember($this->product(), $off, ['it']));
    }

    public function test_is_untouched_while_the_field_equals_the_remembered_value(): void
    {
        $product = $this->product(['off_values' => ['locale' => 'it', 'name' => 'Provolone', 'brand' => null]]);

        $this->assertTrue(OffValues::isUntouched($product, 'name'));
        $this->assertFalse(OffValues::isUntouched($product, 'package_description'));

        $product->name = 'Mio';
        $this->assertFalse(OffValues::isUntouched($product, 'name'));

        $product->brand = null;
        $this->assertTrue(OffValues::isUntouched($product, 'brand'));
        $product->brand = 'X';
        $this->assertFalse(OffValues::isUntouched($product, 'brand'));

        $this->assertFalse(OffValues::isUntouched($this->product(['off_values' => null]), 'name'));
    }
}
