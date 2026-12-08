<?php

namespace Tests\Feature\Api;

use App\Domain\OpenFoodFacts\OffCorrections;
use App\Models\OffProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\AssertsContract;
use Tests\TestCase;

class BarcodeTest extends TestCase
{
    use AssertsContract, RefreshDatabase;

    private const OFF = 'world.openfoodfacts.org/api/v2/product/*';

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::factory()->create());
    }

    public function test_invalid_and_restricted_codes_are_422(): void
    {
        Http::fake();

        $response = $this->getJson('/api/v1/barcodes/abc');
        $response->assertStatus(422)->assertJsonPath('error', 'invalid_barcode')->assertJsonValidationErrors(['code']);
        $this->assertMatchesContract($response, 'get', '/barcodes/{code}');

        $response = $this->getJson('/api/v1/barcodes/2012345678906');
        $response->assertStatus(422)->assertJsonPath('error', 'restricted_barcode')->assertJsonValidationErrors(['code']);
        $this->assertMatchesContract($response, 'get', '/barcodes/{code}');

        Http::assertNothingSent();
        $this->assertSame(0, OffProduct::count());
    }

    public function test_found_product_is_cached_and_truncated(): void
    {
        Http::fake([self::OFF => Http::response(['status' => 1, 'product' => [
            'code' => '8076809513753',
            'product_name' => str_repeat('n', 200),
            'brands' => str_repeat('b', 120),
            'quantity' => str_repeat('q', 70),
            'packagings' => [['shape' => 'en:box', 'material' => 'en:cardboard']],
            'categories_tags' => ['en:pastas', 'en:spaghetti'],
        ]])]);

        $response = $this->getJson('/api/v1/barcodes/8076809513753');

        $response->assertOk()->assertExactJson([
            'barcode' => '8076809513753',
            'found' => true,
            'name' => str_repeat('n', 150),
            'brand' => str_repeat('b', 100),
            'quantity' => str_repeat('q', 50),
            'shape' => 'box',
            'categories' => ['en:pastas', 'en:spaghetti'],
        ]);
        $this->assertMatchesContract($response, 'get', '/barcodes/{code}');

        $second = $this->getJson('/api/v1/barcodes/8076809513753');
        $second->assertOk()->assertJsonPath('found', true);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/api/v2/product/8076809513753')
            && str_contains($request->url(), 'fields=code%2Cproduct_name%2Cproduct_name_it%2Cproduct_name_en%2Cproduct_name_es%2Cbrands%2Cquantity%2Cpackagings%2Cpackaging_shapes_tags%2Ccategories_tags'));
    }

    public function test_barcode_lookup_returns_corrected_values(): void
    {
        Http::fake([self::OFF => Http::response(['status' => 1, 'product' => [
            'code' => '8076809513753',
            'product_name' => 'Joghurt',
            'brands' => 'LIDL',
            'quantity' => '500 g',
            'packagings' => [['shape' => 'en:box']],
        ]])]);
        $this->getJson('/api/v1/barcodes/8076809513753')->assertOk();
        $admin = User::factory()->create();
        $corrections = new OffCorrections;
        $product = OffProduct::find('8076809513753');
        $corrections->correct($product, 'brands', 'Milbona', $admin);
        $corrections->correct($product, 'quantity', null, $admin);
        $corrections->correct($product, 'shape', 'jar', $admin);

        $response = $this->getJson('/api/v1/barcodes/8076809513753');

        $response->assertOk()->assertJson(['brand' => 'Milbona', 'quantity' => null, 'shape' => 'jar', 'name' => 'Joghurt']);
        $this->assertMatchesContract($response, 'get', '/barcodes/{code}');
        Http::assertSentCount(1);
    }

    public function test_the_name_is_in_the_language_of_the_person_then_english_then_the_main_one(): void
    {
        Http::fake([self::OFF => Http::response(['status' => 1, 'product' => [
            'code' => '4056489000000',
            'product_name' => 'Joghurt',
            'product_name_it' => 'Yogurt',
            'product_name_en' => 'Yoghurt',
            'product_name_es' => 'Yogur',
        ]])]);

        Sanctum::actingAs(User::factory()->create(['locale' => 'it']));
        $this->getJson('/api/v1/barcodes/4056489000000')->assertOk()->assertJsonPath('name', 'Yogurt');

        Sanctum::actingAs(User::factory()->create(['locale' => 'en']));
        $this->getJson('/api/v1/barcodes/4056489000000')->assertOk()->assertJsonPath('name', 'Yoghurt');

        // All three languages are kept, whatever the language of the person who asked first.
        $this->assertSame(
            ['Yogurt', 'Yoghurt', 'Yogur'],
            [OffProduct::find('4056489000000')->data['product_name_it'], OffProduct::find('4056489000000')->data['product_name_en'], OffProduct::find('4056489000000')->data['product_name_es']],
        );
        Http::assertSentCount(1);
    }

    public function test_without_the_language_of_the_person_the_name_is_english(): void
    {
        Http::fake([self::OFF => Http::response(['status' => 1, 'product' => [
            'code' => '4056489000000',
            'product_name' => 'Joghurt',
            'product_name_it' => '  ',
            'product_name_en' => 'Yoghurt',
        ]])]);

        Sanctum::actingAs(User::factory()->create(['locale' => 'it']));
        $this->getJson('/api/v1/barcodes/4056489000000')->assertOk()->assertJsonPath('name', 'Yoghurt');
    }

    public function test_without_italian_or_english_the_name_is_the_main_one(): void
    {
        Http::fake([self::OFF => Http::response(['status' => 1, 'product' => [
            'code' => '4056489000000',
            'product_name' => 'Joghurt',
            'product_name_es' => 'Yogur',
        ]])]);

        Sanctum::actingAs(User::factory()->create(['locale' => 'it']));
        $this->getJson('/api/v1/barcodes/4056489000000')->assertOk()->assertJsonPath('name', 'Joghurt');
    }

    public function test_short_codes_are_normalized_to_13_digits(): void
    {
        Http::fake([self::OFF => Http::response(['status' => 0], 200)]);

        $response = $this->getJson('/api/v1/barcodes/012345678905');

        $response->assertOk()->assertJsonPath('barcode', '0012345678905')->assertJsonPath('found', false);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/product/0012345678905'));
    }

    public function test_not_found_is_cached_for_a_day(): void
    {
        Http::fake([self::OFF => Http::response('', 404)]);
        Carbon::setTestNow('2026-12-01 10:00:00');

        $response = $this->getJson('/api/v1/barcodes/0012345678905');
        $response->assertOk()->assertExactJson([
            'barcode' => '0012345678905',
            'found' => false,
            'name' => null,
            'brand' => null,
            'quantity' => null,
            'shape' => null,
            'categories' => [],
        ]);
        $this->assertMatchesContract($response, 'get', '/barcodes/{code}');

        Carbon::setTestNow('2026-12-02 09:00:00');
        $this->getJson('/api/v1/barcodes/0012345678905')->assertOk();
        Http::assertSentCount(1);

        Carbon::setTestNow('2026-12-02 11:00:00');
        $this->getJson('/api/v1/barcodes/0012345678905')->assertOk();
        Http::assertSentCount(2);

        Carbon::setTestNow();
    }

    public function test_unreachable_without_cache_is_503(): void
    {
        Http::fake([self::OFF => fn () => throw new ConnectionException('timeout')]);

        $response = $this->getJson('/api/v1/barcodes/8076809513753');

        $response->assertStatus(503)->assertJsonPath('error', 'lookup_unavailable');
        $this->assertMatchesContract($response, 'get', '/barcodes/{code}');
        $this->assertSame(0, OffProduct::count());
    }

    public function test_rate_limit_and_server_errors_are_503(): void
    {
        Http::fake([self::OFF => Http::sequence()->push('', 429)->push('', 500)]);

        $this->getJson('/api/v1/barcodes/8076809513753')->assertStatus(503);
        $this->getJson('/api/v1/barcodes/8076809513753')->assertStatus(503);
    }

    public function test_the_instance_wide_open_food_facts_limit_answers_503_without_asking(): void
    {
        Http::fake([self::OFF => Http::response('', 404)]);
        config(['comelo.off_requests_per_minute' => 2]);

        $this->getJson('/api/v1/barcodes/8076809513753')->assertOk();
        // Another person of the instance: the limit is not per user.
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/barcodes/0012345678905')->assertOk();

        $response = $this->getJson('/api/v1/barcodes/4006381333931');

        $response->assertStatus(503)->assertJsonPath('error', 'lookup_unavailable');
        $this->assertMatchesContract($response, 'get', '/barcodes/{code}');
        Http::assertSentCount(2);
        $this->assertSame(2, OffProduct::count());
    }

    public function test_a_200_that_is_not_json_is_503_and_not_cached(): void
    {
        Http::fake([self::OFF => Http::response('<html>Maintenance</html>', 200, ['Content-Type' => 'text/html'])]);

        $this->getJson('/api/v1/barcodes/8076809513753')
            ->assertStatus(503)->assertJsonPath('error', 'lookup_unavailable');
        $this->assertSame(0, OffProduct::count());
    }

    public function test_user_agent_header(): void
    {
        config(['comelo.off_user_agent' => 'Comelo/9.9 (https://pantry.example)']);
        Http::fake([self::OFF => Http::response('', 404)]);

        $this->getJson('/api/v1/barcodes/8076809513753')->assertOk();

        Http::assertSent(fn (Request $request) => $request->header('User-Agent') === ['Comelo/9.9 (https://pantry.example)']);
    }

    public function test_lookups_are_limited_to_30_per_minute(): void
    {
        Http::fake();

        for ($i = 0; $i < 30; $i++) {
            $this->getJson('/api/v1/barcodes/abc')->assertStatus(422);
        }

        $this->getJson('/api/v1/barcodes/abc')->assertStatus(429);
    }
}
