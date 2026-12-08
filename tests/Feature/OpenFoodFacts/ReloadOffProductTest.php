<?php

namespace Tests\Feature\OpenFoodFacts;

use App\Domain\OpenFoodFacts\Client;
use App\Domain\OpenFoodFacts\CompleteProducts;
use App\Domain\OpenFoodFacts\ForgetOffProduct;
use App\Domain\OpenFoodFacts\OffCorrections;
use App\Domain\OpenFoodFacts\PropagateOffProducts;
use App\Domain\OpenFoodFacts\ReloadOffProduct;
use App\Domain\OpenFoodFacts\ReloadResult;
use App\Models\Household;
use App\Models\OffProduct;
use App\Models\OffProductChange;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class ReloadOffProductTest extends TestCase
{
    use RefreshDatabase;

    private const BARCODE = '8076809513753';

    private function cached(bool $found = true): OffProduct
    {
        return OffProduct::create([
            'barcode' => self::BARCODE,
            'found' => $found,
            'data' => $found ? ['product_name' => 'Joghurt', 'brands' => 'LIDL'] : null,
            'fetched_at' => now()->subDays(10),
        ]);
    }

    public function test_reload_updates_data_and_keeps_corrections(): void
    {
        $product = $this->cached();
        $admin = User::factory()->create();
        (new OffCorrections)->correct($product, 'brands', 'Milbona', $admin);
        (new OffCorrections)->ratify($product, $admin);
        Http::fake(['world.openfoodfacts.org/*' => Http::response(['status' => 1, 'product' => ['product_name' => 'Joghurt', 'brands' => 'Lidl Italia']])]);

        $result = (new ReloadOffProduct(app(Client::class)))($product);

        $this->assertSame(ReloadResult::Updated, $result);
        $fresh = $product->fresh();
        $this->assertSame('Lidl Italia', $fresh->data['brands']);
        $this->assertTrue($fresh->fetched_at->isToday());
        $this->assertSame('Milbona', $fresh->overrides['brands']['value']);
    }

    public function test_reload_drops_the_ratification_when_off_changed(): void
    {
        $product = $this->cached();
        $admin = User::factory()->create();
        (new OffCorrections)->ratify($product, $admin);
        Http::fake(['world.openfoodfacts.org/*' => Http::response(['status' => 1, 'product' => ['product_name' => 'Joghurt', 'brands' => 'Lidl Italia']])]);

        (new ReloadOffProduct(app(Client::class)))($product);

        $fresh = $product->fresh();
        $this->assertNull($fresh->reviewed_at);
        $this->assertNull($fresh->reviewed_by);
    }

    public function test_reload_keeps_the_ratification_when_nothing_used_changed(): void
    {
        $product = $this->cached();
        $admin = User::factory()->create();
        (new OffCorrections)->ratify($product, $admin);
        Http::fake(['world.openfoodfacts.org/*' => Http::response(['status' => 1, 'product' => ['product_name' => 'Joghurt', 'brands' => 'LIDL', 'ingredients_text' => 'milk']])]);

        (new ReloadOffProduct(app(Client::class)))($product);

        $fresh = $product->fresh();
        $this->assertNotNull($fresh->reviewed_at);
        $this->assertSame($admin->id, $fresh->reviewed_by);
    }

    public function test_reload_not_found_keeps_the_row(): void
    {
        $product = $this->cached();
        Http::fake(['world.openfoodfacts.org/*' => Http::response(['status' => 0], 404)]);

        $result = (new ReloadOffProduct(app(Client::class)))($product);

        $this->assertSame(ReloadResult::NotFound, $result);
        $fresh = $product->fresh();
        $this->assertTrue($fresh->found);
        $this->assertSame('Joghurt', $fresh->data['product_name']);
        $this->assertTrue($fresh->fetched_at->lt(now()->subDays(9)));
    }

    public function test_reload_unavailable_keeps_the_row(): void
    {
        $product = $this->cached();
        Http::fake(['world.openfoodfacts.org/*' => Http::response('', 503)]);

        $result = (new ReloadOffProduct(app(Client::class)))($product);

        $this->assertSame(ReloadResult::Unavailable, $result);
        $fresh = $product->fresh();
        $this->assertTrue($fresh->found);
        $this->assertSame('LIDL', $fresh->data['brands']);
    }

    public function test_reload_respects_the_instance_limit(): void
    {
        $product = $this->cached();
        config(['comelo.off_requests_per_minute' => 1]);
        RateLimiter::hit('off-product', 60);
        Http::fake();

        $result = (new ReloadOffProduct(app(Client::class)))($product);

        $this->assertSame(ReloadResult::Unavailable, $result);
        Http::assertNothingSent();
    }

    public function test_forget_queues_completion_only_for_products_still_to_complete(): void
    {
        config(['queue.default' => 'database']);
        Queue::fake();
        $this->cached();
        $pending = Household::factory()->create();
        $done = Household::factory()->create();
        $other = Household::factory()->create();
        Product::factory()->create(['household_id' => $pending->getKey(), 'barcode' => self::BARCODE, 'off_completed_at' => null]);
        Product::factory()->create(['household_id' => $done->getKey(), 'barcode' => self::BARCODE, 'off_completed_at' => now()]);
        Product::factory()->create(['household_id' => $other->getKey(), 'barcode' => '5449000000996', 'off_completed_at' => null]);

        (new ForgetOffProduct)(self::BARCODE);

        $this->assertNull(OffProduct::find(self::BARCODE));
        Queue::assertPushed(CompleteProducts::class, 1);
        Queue::assertPushed(fn (CompleteProducts $job): bool => $job->householdId === $pending->getKey() && $job->round === 1 && $job->locale === null);
    }

    public function test_forget_of_an_unknown_code_does_nothing(): void
    {
        Queue::fake();

        (new ForgetOffProduct)('5449000000996');

        Queue::assertNothingPushed();
    }

    public function test_reload_queues_it_only_when_data_changed(): void
    {
        Queue::fake();
        $product = $this->cached();
        $household = Household::factory()->create();
        Product::factory()->create(['household_id' => $household->id, 'barcode' => self::BARCODE, 'off_completed_at' => now()]);

        Http::fake(['world.openfoodfacts.org/*' => Http::sequence()
            ->push(['status' => 1, 'product' => ['product_name' => 'Joghurt', 'brands' => 'LIDL']])
            ->push(['status' => 1, 'product' => ['product_name' => 'Joghurt', 'brands' => 'Milbona']])]);
        (new ReloadOffProduct(app(Client::class)))($product);
        Queue::assertNothingPushed();

        (new ReloadOffProduct(app(Client::class)))($product->fresh());
        Queue::assertPushed(PropagateOffProducts::class, fn (PropagateOffProducts $job): bool => $job->householdId === $household->id);
    }

    public function test_reload_of_a_row_that_was_not_found_queues_the_completion(): void
    {
        Queue::fake();
        $product = $this->cached(found: false);
        $owner = User::factory()->create();
        $owner->forceFill(['locale' => 'es'])->save();
        $household = Household::factory()->create();
        $household->members()->attach($owner->id, ['role' => 'owner', 'joined_at' => now()]);
        $deleted = Household::factory()->create();
        Product::factory()->create(['household_id' => $household->id, 'barcode' => self::BARCODE, 'off_completed_at' => null]);
        Product::factory()->create(['household_id' => $deleted->id, 'barcode' => self::BARCODE, 'off_completed_at' => null]);
        $deleted->delete();
        Http::fake(['world.openfoodfacts.org/*' => Http::response(['status' => 1, 'product' => ['product_name' => 'Joghurt']])]);

        (new ReloadOffProduct(app(Client::class)))($product);

        Queue::assertPushed(CompleteProducts::class, 1);
        Queue::assertPushed(CompleteProducts::class, fn (CompleteProducts $job): bool => $job->householdId === $household->id && $job->round === 1 && $job->locale === 'es');
        Queue::assertNotPushed(PropagateOffProducts::class);
    }

    public function test_reload_of_an_older_document_is_still_applied(): void
    {
        $product = $this->cached();
        $product->forceFill(['data' => [...$product->data, 'last_modified_t' => 5000]])->save();
        Http::fake(['world.openfoodfacts.org/*' => Http::response(['status' => 1, 'product' => ['product_name' => 'Joghurt', 'brands' => 'Milbona', 'last_modified_t' => 4000]])]);

        $result = (new ReloadOffProduct(app(Client::class)))($product);

        $this->assertSame(ReloadResult::Updated, $result);
        $this->assertSame('Milbona', $product->fresh()->data['brands']);
        $this->assertSame('reload', OffProductChange::sole()->source);
    }

    public function test_reload_writes_history_with_source_reload(): void
    {
        $product = $this->cached();
        Http::fake(['world.openfoodfacts.org/*' => Http::response(['status' => 1, 'product' => ['product_name' => 'Joghurt', 'brands' => 'Milbona', 'last_modified_t' => 5]])]);

        (new ReloadOffProduct(app(Client::class)))($product);

        $change = OffProductChange::sole();
        $this->assertSame('brands', $change->field);
        $this->assertSame('LIDL', $change->old_value);
        $this->assertSame('Milbona', $change->new_value);
        $this->assertSame('reload', $change->source);
    }
}
