<?php

namespace Tests\Feature\OpenFoodFacts;

use App\Domain\OpenFoodFacts\CompleteProducts;
use App\Domain\OpenFoodFacts\Lookup;
use App\Domain\OpenFoodFacts\OffCorrections;
use App\Domain\Sync\Sequence;
use App\Models\Household;
use App\Models\OffProduct;
use App\Models\Product;
use App\Models\User;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CompleteProductsTest extends TestCase
{
    use RefreshDatabase;

    private const OFF = 'world.openfoodfacts.org/api/v2/product/*';

    private const BARCODE = '8076809513753';

    private function found(): PromiseInterface
    {
        return Http::response(['status' => 1, 'product' => [
            'code' => self::BARCODE,
            'product_name' => str_repeat('n', 200),
            'brands' => 'Barilla',
            'quantity' => '500 g',
            'packagings' => [['shape' => 'en:box']],
            'categories_tags' => ['en:pastas'],
        ]]);
    }

    private function product(Household $household, array $attributes = []): Product
    {
        return Product::factory()->create(['household_id' => $household->id, 'barcode' => self::BARCODE, 'name' => null, ...$attributes]);
    }

    private function complete(Household $household): void
    {
        (new CompleteProducts($household->id))->handle(app(Lookup::class), app(Sequence::class));
    }

    public function test_completion_copies_corrected_values(): void
    {
        Http::fake([self::OFF => $this->found()]);
        $household = Household::factory()->create();
        $product = $this->product($household);
        app(Lookup::class)->find(self::BARCODE);
        $admin = User::factory()->create();
        $corrections = new OffCorrections;
        $off = OffProduct::find(self::BARCODE);
        $corrections->correct($off, 'brands', 'Milbona', $admin);
        $corrections->correct($off, 'quantity', '6 x 125 g', $admin);

        $this->complete($household);

        $product->refresh();
        $this->assertSame('Milbona', $product->brand);
        $this->assertSame('6 x 125 g', $product->package_description);
        $this->assertSame(6, $product->units_per_package);
    }

    public function test_completes_only_null_fields_once_with_new_seq(): void
    {
        Http::fake([self::OFF => $this->found()]);
        Carbon::setTestNow('2026-12-06 12:00:00');
        $household = Household::factory()->create(['last_seq' => 4]);
        $product = $this->product($household, [
            'brand' => 'Mine', 'shape' => 'jar', 'typical_shelf_life_days' => 30, 'opened_shelf_life_days' => 5, 'seq' => 4,
        ]);

        $this->complete($household);

        $product->refresh();
        $this->assertSame(str_repeat('n', 150), $product->name);
        $this->assertSame('Mine', $product->brand);
        $this->assertSame('500 g', $product->package_description);
        $this->assertSame('box', $product->off_shape);
        $this->assertSame('jar', $product->shape);
        $this->assertSame(30, $product->typical_shelf_life_days);
        $this->assertSame(5, $product->opened_shelf_life_days);
        $this->assertEquals(now(), $product->off_completed_at);
        $this->assertSame(5, $product->seq);
        $this->assertSame(5, (int) $household->fresh()->last_seq);
        $this->assertSame(0, DB::table('operations')->count());

        $this->complete($household);

        $this->assertSame(5, $product->fresh()->seq);
        $this->assertSame(5, (int) $household->fresh()->last_seq);
        Http::assertSentCount(1);
        Carbon::setTestNow();
    }

    private function multipack(string $quantity): PromiseInterface
    {
        return Http::response(['status' => 1, 'product' => [
            'code' => self::BARCODE,
            'product_name' => 'Yogurt',
            'quantity' => $quantity,
        ]]);
    }

    public function test_completion_fills_units_per_package_from_the_quantity(): void
    {
        Http::fake([self::OFF => $this->multipack('4 x 125 g')]);
        $household = Household::factory()->create();
        $product = $this->product($household);

        $this->complete($household);

        $this->assertSame(4, $product->fresh()->units_per_package);
        $this->assertSame('4 x 125 g', $product->fresh()->package_description);
    }

    public function test_completion_leaves_an_explicit_1(): void
    {
        Http::fake([self::OFF => $this->multipack('4 x 125 g')]);
        $household = Household::factory()->create();
        $product = $this->product($household, ['units_per_package' => 1]);

        $this->complete($household);

        $this->assertSame(1, $product->fresh()->units_per_package);
    }

    public function test_completion_writes_nothing_when_the_quantity_is_not_a_multipack(): void
    {
        Http::fake([self::OFF => $this->multipack('500 g')]);
        $household = Household::factory()->create();
        $product = $this->product($household);

        $this->complete($household);

        $this->assertNull($product->fresh()->units_per_package);
    }

    public function test_not_found_leaves_product_to_retry(): void
    {
        Http::fake([self::OFF => Http::response('', 404)]);
        $household = Household::factory()->create(['last_seq' => 1]);
        $product = $this->product($household, ['seq' => 1]);

        $this->complete($household);

        $product->refresh();
        $this->assertNull($product->name);
        $this->assertNull($product->off_completed_at);
        $this->assertSame(1, $product->seq);
        $this->assertSame(1, (int) $household->fresh()->last_seq);
    }

    public function test_unavailable_open_food_facts_leaves_product_to_retry(): void
    {
        Http::fake([self::OFF => fn () => throw new ConnectionException('timeout')]);
        $household = Household::factory()->create();
        $product = $this->product($household);

        $this->complete($household);

        $this->assertNull($product->fresh()->off_completed_at);
        $this->assertNull($product->fresh()->name);
    }

    public function test_user_cleared_field_stays_empty(): void
    {
        Http::fake([self::OFF => $this->found()]);
        $household = Household::factory()->create(['last_seq' => 1]);
        $product = $this->product($household, ['seq' => 1]);

        $this->complete($household);
        $this->assertSame('Barilla', $product->fresh()->brand);

        $product->forceFill(['brand' => null])->save();
        $this->complete($household);

        $this->assertNull($product->fresh()->brand);
    }

    public function test_job_is_not_queued_without_pending_products(): void
    {
        Queue::fake();
        config(['queue.default' => 'database']);
        [$user, $household] = $this->householdWithMember();
        $this->product($household, ['off_completed_at' => now()]);

        $this->postSync($user, $household, [])->assertOk();

        Queue::assertNothingPushed();
    }

    public function test_job_is_queued_once_per_household_on_a_real_queue(): void
    {
        Queue::fake();
        config(['queue.default' => 'database']);
        [$user, $household] = $this->householdWithMember();
        $this->product($household);
        $this->product($household, ['id' => (string) Str::uuid(), 'barcode' => '0012345678905']);

        $this->postSync($user, $household, [])->assertOk();

        Queue::assertPushed(CompleteProducts::class, 1);
    }

    public function test_the_job_takes_the_language_of_the_sync_and_names_in_it(): void
    {
        Queue::fake();
        config(['queue.default' => 'database']);
        [$user, $household] = $this->householdWithMember();
        $user->forceFill(['locale' => 'it'])->save();
        $this->product($household);

        $this->postSync($user, $household, [])->assertOk();

        Queue::assertPushed(CompleteProducts::class, fn (CompleteProducts $job) => $job->locale === 'it');

        // On the queue the application speaks English: the name still comes in Italian.
        Http::fake([self::OFF => Http::response(['status' => 1, 'product' => [
            'code' => self::BARCODE, 'product_name' => 'Spaghetti n.5', 'product_name_it' => 'Spaghetti numero 5', 'product_name_en' => 'Spaghetti no. 5',
        ]])]);
        app()->setLocale('en');
        (new CompleteProducts($household->id, 1, 'it'))->handle(app(Lookup::class), app(Sequence::class));

        $this->assertSame('Spaghetti numero 5', Product::where('household_id', $household->id)->first()->name);
    }

    public function test_barcode_changed_during_the_lookup_is_not_completed_with_the_old_data(): void
    {
        $household = Household::factory()->create(['last_seq' => 1]);
        $product = $this->product($household, ['seq' => 1]);
        Http::fake([self::OFF => function () use ($product) {
            // A sync applies a barcode change while Open Food Facts is being asked.
            Product::whereKey($product->id)->update(['barcode' => '0012345678905']);

            return $this->found();
        }]);

        $this->complete($household);

        $product->refresh();
        $this->assertSame('0012345678905', $product->barcode);
        $this->assertNull($product->name);
        $this->assertNull($product->off_completed_at);
        $this->assertSame(1, $product->seq);
        $this->assertSame(1, (int) $household->fresh()->last_seq);
    }

    public function test_only_one_job_is_queued_per_household(): void
    {
        Queue::fake();
        config(['queue.default' => 'database']);
        [$user, $household] = $this->householdWithMember();
        $this->product($household);

        $this->postSync($user, $household, [])->assertOk();
        $this->postSync($user, $household, [])->assertOk();

        Queue::assertPushed(CompleteProducts::class, 1);
    }

    public function test_the_lock_is_released_when_processing_starts_and_outlasts_the_backoff(): void
    {
        $job = new CompleteProducts('01a24c11-fac1-7804-8e11-b3ba784d1df7');

        // A sync arriving while the job runs queues another one for the products it adds.
        $this->assertInstanceOf(ShouldBeUniqueUntilProcessing::class, $job);
        // A lost job must not block the household forever, nor a waiting one lose its lock.
        $this->assertGreaterThan(array_sum($job->backoff()), $job->uniqueFor);
        $this->assertLessThanOrEqual(86400, $job->uniqueFor);
    }

    public function test_last_round_ends_without_queueing_another(): void
    {
        Http::fake([self::OFF => fn () => throw new ConnectionException('timeout')]);
        Queue::fake();
        $household = Household::factory()->create();
        $this->product($household);

        $job = new CompleteProducts($household->id, CompleteProducts::ROUNDS);
        $job->setJob($this->queuedJob());

        $job->handle(app(Lookup::class), app(Sequence::class));

        Queue::assertNothingPushed();
    }

    public function test_earlier_rounds_queue_the_next_one_with_growing_backoff(): void
    {
        Http::fake([self::OFF => fn () => throw new ConnectionException('timeout')]);
        Queue::fake();
        $household = Household::factory()->create();
        $this->product($household);

        $job = new CompleteProducts($household->id, 2, 'it');
        $job->setJob($this->queuedJob());

        $job->handle(app(Lookup::class), app(Sequence::class));

        Queue::assertPushed(CompleteProducts::class, fn (CompleteProducts $next) => $next->householdId === $household->id
            && $next->round === 3
            && $next->locale === 'it'
            && $next->delay === 300
            && $next->connection === 'database'
            && $next->queue === 'off');
        Queue::assertPushed(CompleteProducts::class, 1);
    }

    public function test_the_next_round_is_not_queued_while_another_job_waits(): void
    {
        Http::fake([self::OFF => fn () => throw new ConnectionException('timeout')]);
        Queue::fake();
        $household = Household::factory()->create();
        $this->product($household);

        // A sync queued a job while this one was running: it holds the lock and covers the products.
        CompleteProducts::dispatch($household->id);
        $job = new CompleteProducts($household->id);
        $job->setJob($this->queuedJob());

        $job->handle(app(Lookup::class), app(Sequence::class));

        Queue::assertPushed(CompleteProducts::class, 1);
    }

    public function test_the_sync_driver_does_not_queue_another_round(): void
    {
        Http::fake([self::OFF => fn () => throw new ConnectionException('timeout')]);
        Queue::fake();
        $household = Household::factory()->create();
        $this->product($household);

        $this->complete($household);

        Queue::assertNothingPushed();
    }

    private function queuedJob(): Job
    {
        $queued = \Mockery::mock(Job::class);
        $queued->shouldReceive('getConnectionName')->andReturn('database');
        $queued->shouldReceive('getQueue')->andReturn('off');
        $queued->shouldNotReceive('release');

        return $queued;
    }

    public function test_sync_does_not_wait_for_open_food_facts(): void
    {
        // Queue driver is sync in tests: the job runs after the response.
        $this->assertSame('sync', config('queue.default'));
        $attempts = 0;
        Http::fake([self::OFF => function () use (&$attempts) {
            $attempts++;

            throw new ConnectionException('timeout');
        }]);
        [$user, $household] = $this->householdWithMember();
        $product = $this->product($household);

        $response = $this->postSync($user, $household, []);

        // Open Food Facts timed out after the response: the sync is fine, nothing was written.
        $response->assertOk();
        $this->assertSame(1, $attempts);
        $this->assertNull($product->fresh()->off_completed_at);
    }

    public function test_sync_dispatches_the_job_after_the_response_with_the_sync_driver(): void
    {
        Bus::fake();
        [$user, $household] = $this->householdWithMember();
        $this->product($household);

        $this->postSync($user, $household, [])->assertOk();

        Bus::assertDispatchedAfterResponse(CompleteProducts::class, fn (CompleteProducts $job) => $job->householdId === $household->id);
    }

    public function test_sync_completes_products_after_the_response(): void
    {
        Http::fake([self::OFF => $this->found()]);
        [$user, $household] = $this->householdWithMember();
        $product = $this->product($household);

        $this->postSync($user, $household, [])->assertOk();

        $this->assertSame('Barilla', $product->fresh()->brand);
        $this->assertNotNull($product->fresh()->off_completed_at);
    }

    /**
     * @return array{User, Household}
     */
    private function householdWithMember(): array
    {
        $user = User::factory()->create();
        $household = Household::factory()->create();
        $household->members()->attach($user->id, ['role' => 'owner', 'joined_at' => now()]);

        return [$user, $household];
    }

    /**
     * @param  list<array<string, mixed>>  $operations
     */
    private function postSync(User $user, Household $household, array $operations): TestResponse
    {
        Sanctum::actingAs($user);

        return $this->postJson("/api/v1/households/{$household->id}/sync", ['cursor' => 0, 'operations' => $operations]);
    }

    public function test_completion_remembers_the_values_it_writes_and_the_equal_ones(): void
    {
        Http::fake([self::OFF => Http::response(['status' => 1, 'product' => [
            'code' => self::BARCODE, 'product_name_it' => 'Spaghetti numero 5', 'brands' => 'Barilla', 'quantity' => '500 g',
        ]])]);
        $household = Household::factory()->create();
        // The name came from the proposal of product.create; the brand is empty; the quantity is the person's.
        $product = $this->product($household, ['name' => 'Spaghetti numero 5', 'package_description' => '1 kg']);

        (new CompleteProducts($household->id, 1, 'it'))->handle(app(Lookup::class), app(Sequence::class));

        $product->refresh();
        $this->assertSame('Barilla', $product->brand);
        $this->assertSameJsonObject(['locale' => 'it', 'name' => 'Spaghetti numero 5', 'brand' => 'Barilla'], $product->off_values);
    }

    public function test_filled_empty_name_uses_the_job_locale(): void
    {
        Http::fake([self::OFF => Http::response(['status' => 1, 'product' => [
            'code' => self::BARCODE, 'product_name_it' => 'Spaghetti numero 5', 'product_name_en' => 'Spaghetti no. 5',
        ]])]);
        $household = Household::factory()->create();
        $product = $this->product($household);

        (new CompleteProducts($household->id, 1, 'en'))->handle(app(Lookup::class), app(Sequence::class));

        $product->refresh();
        $this->assertSame('Spaghetti no. 5', $product->name);
        $this->assertSame('en', $product->off_values['locale']);
        $this->assertSame('Spaghetti no. 5', $product->off_values['name']);
    }

    public function test_an_english_name_given_as_a_fallback_is_remembered_in_the_language_of_the_sync(): void
    {
        Http::fake([self::OFF => Http::response(['status' => 1, 'product' => [
            'code' => self::BARCODE, 'product_name_en' => 'Fischstäbchen',
        ]])]);
        $household = Household::factory()->create();
        $household->members()->attach(User::factory()->create(['locale' => 'it'])->getKey(), ['role' => 'owner', 'joined_at' => now()]);
        $product = $this->product($household);

        (new CompleteProducts($household->id, 1, 'it'))->handle(app(Lookup::class), app(Sequence::class));

        // When OFF adds the Italian name, the next update brings it.
        $this->assertSame('Fischstäbchen', $product->fresh()->name);
        $this->assertSame('it', $product->fresh()->off_values['locale']);
    }

    public function test_not_found_leaves_no_remembered_values(): void
    {
        Http::fake([self::OFF => Http::response(['status' => 0])]);
        $household = Household::factory()->create();
        $product = $this->product($household);

        $this->complete($household);

        $this->assertNull($product->fresh()->off_values);
    }
}
