<?php

namespace Tests\Feature\OpenFoodFacts;

use App\Domain\OpenFoodFacts\PropagateOffProducts;
use App\Domain\Sync\Sequence;
use App\Models\Household;
use App\Models\OffProduct;
use App\Models\Operation;
use App\Models\Product;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PropagateOffProductsTest extends TestCase
{
    use RefreshDatabase;

    private const BARCODE = '8076809513753';

    private function off(array $data = []): OffProduct
    {
        return OffProduct::updateOrCreate(['barcode' => self::BARCODE], [
            'found' => true,
            'data' => [
                'product_name_it' => 'Yogurt',
                'brands' => 'Milbona',
                'quantity' => '500 g',
                'packagings' => [['shape' => 'en:box']],
                'categories_tags' => ['en:pastas'],
                ...$data,
            ],
            'fetched_at' => now(),
        ]);
    }

    /**
     * A completed product holding the values remembered in off_values.
     */
    private function product(Household $household, array $attributes = [], ?array $remembered = null): Product
    {
        return Product::factory()->create([
            'household_id' => $household->id,
            'barcode' => self::BARCODE,
            'name' => 'Yogurt',
            'brand' => 'LIDL',
            'package_description' => '500 g',
            'units_per_package' => null,
            'off_shape' => 'box',
            'off_completed_at' => now(),
            'off_values' => $remembered ?? ['locale' => 'it', 'name' => 'Yogurt', 'brand' => 'LIDL', 'package_description' => '500 g', 'units_per_package' => null],
            'seq' => 1,
            ...$attributes,
        ]);
    }

    private function propagate(Household $household, array $barcodes = [self::BARCODE]): void
    {
        (new PropagateOffProducts($household->id, $barcodes))->handle(app(Sequence::class));
    }

    public function test_untouched_fields_take_the_new_effective_value(): void
    {
        $this->off();
        $household = Household::factory()->create(['last_seq' => 1]);
        $product = $this->product($household);

        $this->propagate($household);

        $product->refresh();
        $this->assertSame('Milbona', $product->brand);
        $this->assertSame('Milbona', $product->off_values['brand']);
        $this->assertSame('it', $product->off_values['locale']);
        $this->assertSame(2, $product->seq);
        $this->assertSame(2, $household->fresh()->last_seq);
    }

    public function test_edited_fields_are_kept(): void
    {
        $this->off();
        $household = Household::factory()->create();
        $product = $this->product($household, ['brand' => 'Mia marca']);

        $this->propagate($household);

        $product->refresh();
        $this->assertSame('Mia marca', $product->brand);
        $this->assertSame('LIDL', $product->off_values['brand']);
    }

    public function test_fields_without_a_remembered_key_are_never_touched(): void
    {
        $this->off();
        $household = Household::factory()->create();
        $product = $this->product($household, ['brand' => 'LIDL'], ['locale' => 'it']);

        $this->propagate($household);

        $product->refresh();
        $this->assertSame('LIDL', $product->brand);
        $this->assertSameJsonObject(['locale' => 'it'], $product->off_values);
    }

    public function test_a_new_null_is_written(): void
    {
        $this->off(['quantity' => null]);
        $household = Household::factory()->create();
        $product = $this->product($household);

        $this->propagate($household);

        $product->refresh();
        $this->assertNull($product->package_description);
        $this->assertNull($product->off_values['package_description']);
    }

    public function test_a_value_added_on_off_reaches_an_empty_field(): void
    {
        $this->off();
        $household = Household::factory()->create();
        $product = $this->product($household, ['brand' => null], ['locale' => 'it', 'brand' => null]);

        $this->propagate($household);

        $product->refresh();
        $this->assertSame('Milbona', $product->brand);
        $this->assertSame('Milbona', $product->off_values['brand']);
    }

    public function test_name_keeps_the_remembered_language(): void
    {
        $this->off(['product_name_en' => 'Yoghurt', 'quantity' => '400 g']);
        $household = Household::factory()->create();
        $product = $this->product($household, ['brand' => 'Milbona'], ['locale' => 'it', 'name' => 'Yogurt', 'brand' => 'Milbona', 'package_description' => '500 g']);

        $this->propagate($household);

        $product->refresh();
        $this->assertSame('Yogurt', $product->name);
        $this->assertSame('400 g', $product->package_description);
    }

    public function test_units_per_package_follow_the_new_quantity(): void
    {
        $this->off(['quantity' => '2 x 150 g']);
        $household = Household::factory()->create();
        $product = $this->product($household);
        $other = Household::factory()->create();
        $edited = $this->product($other, ['units_per_package' => 4]);

        $this->propagate($household);
        $this->propagate($other);

        $product->refresh();
        $this->assertSame(2, $product->units_per_package);
        $this->assertSame(2, $product->off_values['units_per_package']);
        $this->assertSame(4, $edited->fresh()->units_per_package);
    }

    public function test_units_per_package_stay_when_the_person_owns_the_package_description(): void
    {
        $this->off(['quantity' => '4 x 125 g']);
        $household = Household::factory()->create();
        $product = $this->product($household, ['package_description' => '1 kg'], ['locale' => 'it', 'name' => 'Yogurt', 'brand' => 'LIDL', 'units_per_package' => null]);

        $this->propagate($household);

        $product->refresh();
        $this->assertSame('1 kg', $product->package_description);
        $this->assertNull($product->units_per_package);
        $this->assertNull($product->off_values['units_per_package']);
    }

    public function test_off_shape_always_follows(): void
    {
        $this->off(['packagings' => [['shape' => 'en:bottle']], 'categories_tags' => []]);
        $household = Household::factory()->create();
        $product = $this->product($household, ['shape' => 'jar'], ['locale' => 'it']);

        $this->propagate($household);

        $product->refresh();
        $this->assertSame('bottle', $product->off_shape);
        $this->assertSame('jar', $product->shape);
    }

    public function test_nothing_changed_means_no_new_seq(): void
    {
        $this->off(['brands' => 'LIDL']);
        $household = Household::factory()->create(['last_seq' => 1]);
        $product = $this->product($household);

        $this->propagate($household);

        $this->assertSame(1, $product->fresh()->seq);
        $this->assertSame(1, $household->fresh()->last_seq);
    }

    public function test_edit_after_dispatch_wins(): void
    {
        $this->off();
        $household = Household::factory()->create();
        $product = $this->product($household);
        $job = new PropagateOffProducts($household->id, [self::BARCODE]);

        $product->update(['brand' => 'Mia marca']);
        $job->handle(app(Sequence::class));

        $this->assertSame('Mia marca', $product->fresh()->brand);
    }

    public function test_changed_barcode_and_deleted_household_are_skipped(): void
    {
        $this->off();
        $household = Household::factory()->create();
        $moved = $this->product($household, ['barcode' => '5449000000996']);
        $gone = Household::factory()->create();
        $inGone = $this->product($gone);
        $gone->delete();

        $this->propagate($household);
        $this->propagate($gone);

        $this->assertSame('LIDL', $moved->fresh()->brand);
        $this->assertSame('LIDL', $inGone->fresh()->brand);
    }

    public function test_pending_products_are_skipped(): void
    {
        $this->off();
        $household = Household::factory()->create();
        $product = $this->product($household, ['off_completed_at' => null]);

        $this->propagate($household);

        $this->assertSame('LIDL', $product->fresh()->brand);
    }

    public function test_no_operations_row_is_written(): void
    {
        $this->off();
        $household = Household::factory()->create();
        $this->product($household);

        $this->propagate($household);

        $this->assertSame(0, Operation::count());
    }

    public function test_dispatch_queues_one_job_per_live_household_with_completed_products(): void
    {
        Queue::fake();
        $a = Household::factory()->create();
        $b = Household::factory()->create();
        $gone = Household::factory()->create();
        $pending = Household::factory()->create();
        $this->product($a);
        $this->product($b);
        $this->product($gone);
        $this->product($pending, ['off_completed_at' => null]);
        $gone->delete();

        $count = PropagateOffProducts::dispatchForBarcodes([self::BARCODE]);

        $this->assertSame(2, $count);
        Queue::assertPushed(PropagateOffProducts::class, 2);
        Queue::assertPushed(PropagateOffProducts::class, fn (PropagateOffProducts $job): bool => $job->householdId === $a->id && $job->barcodes === [self::BARCODE]);
        $this->assertSame(2, PropagateOffProducts::householdsWith(self::BARCODE));
        $this->assertSame(0, PropagateOffProducts::dispatchForBarcodes([]));
    }

    public function test_unique_id_depends_on_the_household_and_the_codes(): void
    {
        $job = new PropagateOffProducts('h1', ['b', 'a']);

        $this->assertInstanceOf(ShouldBeUniqueUntilProcessing::class, $job);
        $this->assertSame($job->uniqueId(), (new PropagateOffProducts('h1', ['a', 'b']))->uniqueId());
        $this->assertNotSame($job->uniqueId(), (new PropagateOffProducts('h1', ['a']))->uniqueId());
        $this->assertNotSame($job->uniqueId(), (new PropagateOffProducts('h2', ['a', 'b']))->uniqueId());
    }
}
