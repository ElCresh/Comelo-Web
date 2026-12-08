<?php

namespace Tests\Feature\Api;

use App\Models\User;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\AssertsContract;
use Tests\TestCase;

class ProductSearchTest extends TestCase
{
    use AssertsContract, RefreshDatabase;

    private const SEARCH = 'search.openfoodfacts.org/search*';

    private function hits(): PromiseInterface
    {
        return Http::response(['hits' => [
            [
                'code' => '4006381333931',
                'product_name' => 'Greek yogurt',
                'product_name_it' => 'Yogurt greco',
                'brands' => ['xx:example-dairy'],
                'quantity' => '4 x 125 g',
                'packagings' => [['shape' => 'en:jar']],
                'categories' => ['en:yogurts'],
            ],
            // Restricted-circulation code: never a product barcode.
            ['code' => '2012345678906', 'product_name' => 'Yogurt from the counter'],
            // No name in any language.
            ['code' => '8076809513753', 'brands' => ['xx:somebody']],
            ['code' => '76808005', 'product_name' => 'Plain yogurt'],
        ]]);
    }

    /**
     * @return array<string, string>
     */
    private static function sentQuery(Request $request): array
    {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return $query;
    }

    public function test_results_are_in_the_language_of_the_account(): void
    {
        Sanctum::actingAs(User::factory()->create(['locale' => 'it']));
        Http::fake([self::SEARCH => $this->hits()]);

        $response = $this->getJson('/api/v1/products/search?q=yogurt');

        $response->assertOk()->assertExactJson(['results' => [
            ['barcode' => '4006381333931', 'name' => 'Yogurt greco', 'brand' => 'example-dairy', 'quantity' => '4 x 125 g', 'shape' => 'jar'],
            ['barcode' => '0000076808005', 'name' => 'Plain yogurt', 'brand' => null, 'quantity' => null, 'shape' => null],
        ]]);
        $this->assertMatchesContract($response, 'get', '/products/search');

        Http::assertSent(fn (Request $request): bool => self::sentQuery($request)['q'] === 'yogurt'
            && self::sentQuery($request)['langs'] === 'it,en');
    }

    public function test_the_account_locale_wins_over_the_request_language(): void
    {
        Sanctum::actingAs(User::factory()->create(['locale' => 'en']));
        Http::fake([self::SEARCH => $this->hits()]);

        $response = $this->getJson('/api/v1/products/search?q=yogurt', ['Accept-Language' => 'it']);

        $response->assertOk()->assertJsonPath('results.0.name', 'Greek yogurt');
        $this->assertMatchesContract($response, 'get', '/products/search');

        Http::assertSent(fn (Request $request): bool => self::sentQuery($request)['langs'] === 'en');
    }

    public function test_nothing_found_is_an_empty_list(): void
    {
        Sanctum::actingAs(User::factory()->create());
        Http::fake([self::SEARCH => Http::response(['hits' => []])]);

        $response = $this->getJson('/api/v1/products/search?q=nothing+like+this');

        $response->assertOk()->assertExactJson(['results' => []]);
        $this->assertMatchesContract($response, 'get', '/products/search');
    }

    public function test_missing_short_and_long_texts_are_422(): void
    {
        Sanctum::actingAs(User::factory()->create());
        Http::fake([self::SEARCH => Http::response(['hits' => []])]);

        foreach (['/api/v1/products/search', '/api/v1/products/search?q=yo', '/api/v1/products/search?q=+yo+', '/api/v1/products/search?q='.str_repeat('a', 101)] as $url) {
            $response = $this->getJson($url);

            $response->assertStatus(422)->assertJsonPath('error', 'invalid_data')->assertJsonValidationErrors(['q']);
            $this->assertMatchesContract($response, 'get', '/products/search');
        }

        $this->getJson('/api/v1/products/search?q='.str_repeat('a', 100))->assertOk();

        Http::assertSentCount(1);
    }

    public function test_open_food_facts_errors_are_503(): void
    {
        Sanctum::actingAs(User::factory()->create());
        Http::fake([self::SEARCH => Http::sequence()
            ->push('', 500)
            ->pushResponse(fn () => throw new ConnectionException('timeout'))]);

        $response = $this->getJson('/api/v1/products/search?q=yogurt');

        $response->assertStatus(503)->assertExactJson([
            'error' => 'search_unavailable',
            'message' => __('comelo.errors.search_unavailable'),
        ]);
        $this->assertMatchesContract($response, 'get', '/products/search');
    }

    public function test_the_instance_limit_answers_503_without_asking(): void
    {
        config(['comelo.off_searches_per_minute' => 1]);
        Http::fake([self::SEARCH => $this->hits()]);

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/products/search?q=yogurt')->assertOk();

        // Another person of the instance: the limit is not per user.
        Sanctum::actingAs(User::factory()->create());
        $response = $this->getJson('/api/v1/products/search?q=pesto');

        $response->assertStatus(503)->assertJsonPath('error', 'search_unavailable');
        $this->assertMatchesContract($response, 'get', '/products/search');
        Http::assertSentCount(1);
    }

    public function test_searches_are_limited_to_10_per_minute_per_person(): void
    {
        Sanctum::actingAs(User::factory()->create());
        Http::fake();

        for ($i = 0; $i < 10; $i++) {
            $this->getJson('/api/v1/products/search?q=yo')->assertStatus(422);
        }

        $response = $this->getJson('/api/v1/products/search?q=yo');
        $response->assertStatus(429)->assertJsonPath('error', 'too_many_requests');
        $this->assertMatchesContract($response, 'get', '/products/search');

        // Another person has their own limit.
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/products/search?q=yo')->assertStatus(422);
    }

    public function test_a_token_is_required(): void
    {
        Http::fake();

        $response = $this->getJson('/api/v1/products/search?q=yogurt');

        $response->assertStatus(401)->assertJsonPath('error', 'unauthenticated');
        $this->assertMatchesContract($response, 'get', '/products/search');
        Http::assertNothingSent();
    }

    public function test_the_same_text_asks_open_food_facts_once(): void
    {
        Sanctum::actingAs(User::factory()->create(['locale' => 'en']));
        Http::fake([self::SEARCH => $this->hits()]);

        $first = $this->getJson('/api/v1/products/search?q=yogurt')->assertOk();
        $second = $this->getJson('/api/v1/products/search?q=Yogurt')->assertOk();

        $this->assertSame($first->json(), $second->json());
        Http::assertSentCount(1);
    }
}
