<?php

namespace Tests\Feature\OpenFoodFacts;

use App\Domain\OpenFoodFacts\Lookup;
use App\Domain\OpenFoodFacts\OffCorrections;
use App\Domain\OpenFoodFacts\PropagateOffProducts;
use App\Models\Household;
use App\Models\OffProduct;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use Tests\TestCase;

class OffCorrectionsTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $data = [], bool $found = true): OffProduct
    {
        return OffProduct::create([
            'barcode' => '8076809513753',
            'found' => $found,
            'data' => $found ? [
                'product_name' => 'Joghurt',
                'product_name_it' => 'Yogurt',
                'product_name_en' => 'Yoghurt',
                'brands' => 'LIDL',
                'quantity' => '500 g',
                'packagings' => [['shape' => 'en:box']],
                'categories_tags' => ['en:pastas'],
                ...$data,
            ] : null,
            'fetched_at' => now(),
        ]);
    }

    public function test_correction_wins_over_off(): void
    {
        $product = $this->product();

        (new OffCorrections)->correct($product, 'brands', 'Milbona', User::factory()->create());

        $this->assertSame('Milbona', Lookup::fields($product->fresh())['brand']);
    }

    public function test_null_correction_keeps_the_field_empty(): void
    {
        $product = $this->product();

        (new OffCorrections)->correct($product, 'quantity', null, User::factory()->create());

        $this->assertNull(Lookup::fields($product->fresh())['quantity']);
    }

    public function test_name_rule_uses_effective_values(): void
    {
        $product = $this->product();

        (new OffCorrections)->correct($product, 'product_name_it', 'Yogurt greco', User::factory()->create());

        $product = $product->fresh();
        $this->assertSame('Yogurt greco', Lookup::fields($product, 'it')['name']);
        $this->assertSame('Yoghurt', Lookup::fields($product, 'en')['name']);
    }

    public function test_shape_correction_replaces_the_derived_shape(): void
    {
        $product = $this->product();
        $this->assertSame('box', Lookup::fields($product)['shape']);

        (new OffCorrections)->correct($product, 'shape', 'jar', User::factory()->create());

        $this->assertSame('jar', Lookup::fields($product->fresh())['shape']);
        $this->assertSame('box', (new OffCorrections)->offValue($product->fresh(), 'shape'));
    }

    public function test_data_is_never_changed_by_corrections(): void
    {
        $product = $this->product();
        $before = $product->data;
        $corrections = new OffCorrections;
        $user = User::factory()->create();

        $corrections->correct($product, 'brands', 'Milbona', $user);
        $corrections->correct($product, 'shape', 'jar', $user);
        $this->assertEquals($before, $product->fresh()->data);

        $corrections->realign($product);
        $this->assertEquals($before, $product->fresh()->data);
    }

    public function test_entry_stores_off_value_author_and_time(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $product = $this->product();
        $user = User::factory()->create();

        (new OffCorrections)->correct($product, 'brands', 'Milbona', $user);

        $entry = $product->fresh()->overrides['brands'];
        $this->assertSame('Milbona', $entry['value']);
        $this->assertSame('LIDL', $entry['off_value']);
        $this->assertSame($user->id, $entry['by']);
        $this->assertSame(Carbon::parse('2026-12-08 10:00:00')->toIso8601String(), $entry['at']);
    }

    public function test_effective_data_overlays_corrections(): void
    {
        $product = $this->product();
        $corrections = new OffCorrections;

        $this->assertArrayNotHasKey('shape', $corrections->effectiveData($product));

        $corrections->correct($product, 'brands', 'Milbona', User::factory()->create());
        $corrections->correct($product, 'shape', 'jar', User::factory()->create());

        $effective = $corrections->effectiveData($product->fresh());
        $this->assertSame('Milbona', $effective['brands']);
        $this->assertSame('jar', $effective['shape']);
        $this->assertSame('500 g', $effective['quantity']);
    }

    public function test_realign_removes_one_or_all_corrections(): void
    {
        $product = $this->product();
        $corrections = new OffCorrections;
        $user = User::factory()->create();
        $corrections->correct($product, 'brands', 'Milbona', $user);
        $corrections->correct($product, 'quantity', '1 kg', $user);

        $corrections->realign($product, 'brands');
        $this->assertSame(['quantity'], array_keys($product->fresh()->overrides));

        $corrections->realign($product);
        $this->assertNull($product->fresh()->overrides);
        $this->assertSame('LIDL', Lookup::fields($product->fresh())['brand']);
    }

    public function test_correcting_removes_the_ratification(): void
    {
        $product = $this->product();
        $corrections = new OffCorrections;
        $user = User::factory()->create();

        $corrections->ratify($product, $user);
        $this->assertNotNull($product->fresh()->reviewed_at);
        $this->assertSame($user->id, $product->fresh()->reviewed_by);

        $corrections->correct($product, 'brands', 'Milbona', $user);
        $this->assertNull($product->fresh()->reviewed_at);
        $this->assertNull($product->fresh()->reviewed_by);
    }

    public function test_off_changed_is_detected(): void
    {
        $product = $this->product();
        $corrections = new OffCorrections;
        $corrections->correct($product, 'brands', 'Milbona', User::factory()->create());
        $this->assertSame([], $corrections->offChangedFields($product->fresh()));

        $product->update(['data' => [...$product->data, 'brands' => 'Lidl Italia']]);

        $this->assertSame(['brands'], $corrections->offChangedFields($product->fresh()));
    }

    public function test_only_correctable_fields_and_lengths(): void
    {
        $product = $this->product();
        $corrections = new OffCorrections;
        $user = User::factory()->create();

        $accepted = [
            ['product_name', str_repeat('n', 150)],
            ['brands', str_repeat('b', 100)],
            ['quantity', str_repeat('q', 50)],
            ['shape', 'egg-carton'],
        ];
        foreach ($accepted as [$field, $value]) {
            $corrections->correct($product, $field, $value, $user);
        }

        $rejected = [
            ['categories_tags', 'x'],
            ['product_name', str_repeat('n', 151)],
            ['brands', str_repeat('b', 101)],
            ['quantity', str_repeat('q', 51)],
            ['shape', 'cube'],
        ];
        foreach ($rejected as [$field, $value]) {
            try {
                $corrections->correct($product, $field, $value, $user);
                $this->fail("{$field} accepted");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_not_found_products_cannot_be_corrected(): void
    {
        $product = $this->product(found: false);

        $this->expectException(InvalidArgumentException::class);

        (new OffCorrections)->correct($product, 'brands', 'Milbona', User::factory()->create());
    }

    private function completedIn(OffProduct $product): Household
    {
        $household = Household::factory()->create();
        Product::factory()->create(['household_id' => $household->id, 'barcode' => $product->barcode, 'off_completed_at' => now()]);

        return $household;
    }

    public function test_correct_queues_the_propagation(): void
    {
        Queue::fake();
        $product = $this->product();
        $household = $this->completedIn($product);

        (new OffCorrections)->correct($product, 'brands', 'Milbona', User::factory()->create());

        Queue::assertPushed(PropagateOffProducts::class, fn (PropagateOffProducts $job): bool => $job->householdId === $household->id && $job->barcodes === ['8076809513753']);
    }

    public function test_realign_queues_the_propagation(): void
    {
        $product = $this->product();
        $household = $this->completedIn($product);
        (new OffCorrections)->correct($product, 'brands', 'Milbona', User::factory()->create());
        Queue::fake();

        (new OffCorrections)->realign($product, 'brands');

        Queue::assertPushed(PropagateOffProducts::class, fn (PropagateOffProducts $job): bool => $job->householdId === $household->id);
    }

    public function test_ratify_queues_nothing(): void
    {
        Queue::fake();
        $product = $this->product();
        $this->completedIn($product);

        (new OffCorrections)->ratify($product, User::factory()->create());

        Queue::assertNothingPushed();
    }
}
