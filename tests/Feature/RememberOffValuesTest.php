<?php

namespace Tests\Feature;

use App\Domain\OpenFoodFacts\PropagateOffProducts;
use App\Domain\Sync\Sequence;
use App\Models\Household;
use App\Models\OffProduct;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class RememberOffValuesTest extends TestCase
{
    use RefreshDatabase;

    private const BARCODE = '8076809513753';

    private function off(array $data, string $barcode = self::BARCODE): void
    {
        OffProduct::create(['barcode' => $barcode, 'found' => true, 'data' => $data, 'fetched_at' => now()]);
    }

    private function householdWithOwner(string $locale): Household
    {
        $household = Household::factory()->create(['last_seq' => 3]);
        $household->members()->attach(User::factory()->create(['locale' => $locale])->getKey(), ['role' => 'owner', 'joined_at' => now()]);

        return $household;
    }

    private function product(Household $household, array $attributes = []): Product
    {
        return Product::factory()->create([
            'household_id' => $household->id, 'barcode' => self::BARCODE, 'name' => 'Spaghetti no. 5', 'brand' => 'Barilla',
            'package_description' => '500 g', 'off_completed_at' => now(), 'off_values' => null, 'seq' => 3, ...$attributes,
        ]);
    }

    public function test_fills_products_completed_before(): void
    {
        $this->off(['product_name_it' => 'Spaghetti numero 5', 'product_name_en' => 'Spaghetti no. 5', 'brands' => 'Barilla', 'quantity' => '500 g']);
        $household = $this->householdWithOwner('en');
        $completed = $this->product($household);
        $pending = $this->product($household, ['barcode' => '5449000000996', 'off_completed_at' => null]);
        $this->off(['product_name_en' => 'Cola'], '5449000000996');
        $nobarcode = $this->product($household, ['barcode' => null]);

        $this->artisan('comelo:off-remember-values')
            ->expectsOutput('Remembered Open Food Facts values on 1 product(s).')
            ->assertSuccessful();

        $this->assertSameJsonObject(
            ['locale' => 'en', 'name' => 'Spaghetti no. 5', 'brand' => 'Barilla', 'package_description' => '500 g', 'units_per_package' => null],
            $completed->fresh()->off_values,
        );
        $this->assertNull($pending->fresh()->off_values);
        $this->assertNull($nobarcode->fresh()->off_values);
    }

    public function test_the_languages_of_the_members_are_tried_the_owners_first(): void
    {
        $this->off(['product_name_it' => 'Spaghetti', 'product_name_en' => 'Spaghetti', 'product_name_es' => 'Espaguetis']);
        $owner = $this->householdWithOwner('es');
        $owner->members()->attach(User::factory()->create(['locale' => 'it'])->getKey(), ['role' => 'member', 'joined_at' => now()]);
        $other = $this->householdWithOwner('en');
        $first = $this->product($owner, ['name' => 'Spaghetti']);
        $second = $this->product($other, ['name' => 'Spaghetti']);

        $this->artisan('comelo:off-remember-values')->assertSuccessful();

        // Spanish has another name; the Italian member's language has exactly this one.
        $this->assertSame('it', $first->fresh()->off_values['locale']);
        $this->assertSame('en', $second->fresh()->off_values['locale']);
    }

    public function test_an_english_name_received_as_a_fallback_gets_the_name_of_the_language(): void
    {
        // Completed in Italian when OFF had only the English name; the Italian one came later.
        $this->off(['product_name_it' => 'Bastoncini di pesce', 'product_name_en' => 'Fischstäbchen']);
        $household = $this->householdWithOwner('it');
        $product = $this->product($household, ['name' => 'Fischstäbchen']);

        $this->artisan('comelo:off-remember-values')->assertSuccessful();

        $this->assertSame(['it', 'Fischstäbchen'], [$product->fresh()->off_values['locale'], $product->fresh()->off_values['name']]);

        (new PropagateOffProducts($household->id, [self::BARCODE]))->handle(app(Sequence::class));

        $this->assertSame('Bastoncini di pesce', $product->fresh()->name);
    }

    public function test_again_works_out_the_values_remembered_by_the_earlier_rule(): void
    {
        $this->off(['product_name_it' => 'Bastoncini di pesce', 'product_name_en' => 'Fischstäbchen', 'brands' => 'Barilla', 'quantity' => '500 g']);
        $product = $this->product($this->householdWithOwner('it'), [
            'name' => 'Fischstäbchen',
            'off_values' => ['locale' => 'en', 'name' => 'Fischstäbchen', 'brand' => 'Barilla', 'package_description' => '500 g', 'units_per_package' => null],
        ]);
        Queue::fake();

        $this->artisan('comelo:off-remember-values')->assertSuccessful();
        $this->assertSame('en', $product->fresh()->off_values['locale']);

        $this->artisan('comelo:off-remember-values', ['--again' => true])->assertSuccessful();

        $this->assertSame('it', $product->fresh()->off_values['locale']);
        Queue::assertPushed(PropagateOffProducts::class);
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $this->off(['product_name_en' => 'Spaghetti no. 5', 'brands' => 'Barilla', 'quantity' => '500 g']);
        $product = $this->product($this->householdWithOwner('en'));

        $this->artisan('comelo:off-remember-values')->assertSuccessful();
        $first = $product->fresh()->off_values;
        $this->artisan('comelo:off-remember-values')
            ->expectsOutput('Remembered Open Food Facts values on 0 product(s).')
            ->assertSuccessful();

        $this->assertSame($first, $product->fresh()->off_values);
    }

    public function test_seq_is_not_changed(): void
    {
        $this->off(['product_name_en' => 'Spaghetti no. 5', 'brands' => 'Barilla', 'quantity' => '500 g']);
        $household = $this->householdWithOwner('en');
        $product = $this->product($household);

        $this->artisan('comelo:off-remember-values')->assertSuccessful();

        $this->assertSame(3, $product->fresh()->seq);
        $this->assertSame(3, (int) $household->fresh()->last_seq);
        $this->assertSame(0, DB::table('operations')->count());
    }

    public function test_products_of_deleted_households_are_skipped(): void
    {
        $this->off(['product_name_en' => 'Spaghetti no. 5']);
        $household = $this->householdWithOwner('en');
        $product = $this->product($household);
        $household->delete();

        $this->artisan('comelo:off-remember-values')->assertSuccessful();

        $this->assertNull($product->fresh()->off_values);
    }

    public function test_products_missing_from_the_cache_are_skipped(): void
    {
        $product = $this->product($this->householdWithOwner('en'));

        $this->artisan('comelo:off-remember-values')->assertSuccessful();

        $this->assertNull($product->fresh()->off_values);
    }

    public function test_values_received_before_a_correction_are_remembered_and_the_correction_is_brought(): void
    {
        Queue::fake();
        OffProduct::forceCreate([
            'barcode' => self::BARCODE, 'found' => true, 'fetched_at' => now(),
            'data' => ['product_name_en' => 'Spaghetti no. 5', 'brands' => 'Barilla', 'quantity' => '500 g'],
            'overrides' => ['brands' => ['value' => 'Barilla S.p.A.', 'off_value' => 'Barilla', 'by' => null, 'at' => now()->toIso8601String()]],
        ]);
        $this->off(['product_name_en' => 'Cola'], '5449000000996');
        $household = $this->householdWithOwner('en');
        $product = $this->product($household);
        $this->product($household, ['barcode' => '5449000000996', 'name' => 'Cola', 'brand' => null, 'package_description' => null]);

        $this->artisan('comelo:off-remember-values')->assertSuccessful();

        $this->assertSame('Barilla', $product->fresh()->off_values['brand']);
        Queue::assertPushed(PropagateOffProducts::class, 1);
        Queue::assertPushed(PropagateOffProducts::class, fn ($job) => $job->householdId === $household->id && $job->barcodes === [self::BARCODE]);
    }
}
