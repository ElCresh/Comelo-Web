<?php

namespace Tests\Feature\OpenFoodFacts;

use App\Domain\OpenFoodFacts\Client;
use App\Domain\OpenFoodFacts\OffCorrections;
use App\Domain\OpenFoodFacts\OpenFoodFactsUnavailable;
use App\Models\OffProduct;
use App\Models\User;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SearchTest extends TestCase
{
    use RefreshDatabase;

    private const SEARCH = 'search.openfoodfacts.org/search*';

    private const PRODUCT = 'world.openfoodfacts.org/api/v2/product/*';

    private function hits(): PromiseInterface
    {
        return Http::response(['hits' => [
            [
                'code' => '8076809513753',
                'product_name' => 'Barilla PESTO alla GENOVESE',
                'product_name_it' => 'Pesto alla genovese',
                'brands' => ['xx:barilla'],
                'quantity' => '190 g',
                'packagings' => [['shape' => 'en:lid'], ['shape' => 'en:jar']],
                'categories' => ['en:sauces', 'en:pestos'],
            ],
            // Restricted-circulation code: never a product barcode.
            ['code' => '2012345678906', 'product_name' => 'Croccante'],
            // No name in any language.
            ['code' => '4006381333931', 'brands' => ['xx:somebody']],
            [
                'code' => '76808005',
                'product_name' => 'Spaghetti',
                'brands' => ['xx:Barilla', 'xx:Academia Barilla'],
                'categories' => ['en:pastas'],
            ],
        ]]);
    }

    private function client(): Client
    {
        return app(Client::class);
    }

    public function test_search_returns_mapped_products(): void
    {
        config(['comelo.off_user_agent' => 'Comelo/0.1.0 (https://comelo.example)']);
        Http::fake([self::SEARCH => $this->hits()]);

        $results = $this->client()->search('  Pesto   GENOVESE: (fresco) ', 'it');

        $this->assertSame([
            ['barcode' => '8076809513753', 'name' => 'Pesto alla genovese', 'brand' => 'barilla', 'quantity' => '190 g', 'shape' => 'jar'],
            ['barcode' => '0000076808005', 'name' => 'Spaghetti', 'brand' => 'Barilla, Academia Barilla', 'quantity' => null, 'shape' => 'bag'],
        ], $results);

        Http::assertSent(function (Request $request): bool {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return str_starts_with($request->url(), 'https://search.openfoodfacts.org/search?')
                && $request->method() === 'GET'
                && $request->header('User-Agent') === ['Comelo/0.1.0 (https://comelo.example)']
                && $query['q'] === 'pesto genovese fresco'
                && $query['langs'] === 'it,en'
                && $query['fields'] === 'code,product_name,product_name_it,brands,quantity,packagings,categories'
                && $query['page_size'] === '10';
        });
    }

    public function test_search_sends_at_most_one_hundred_characters(): void
    {
        Http::fake([self::SEARCH => $this->hits()]);

        $this->client()->search(str_repeat('è', 150), 'it');

        Http::assertSent(function (Request $request): bool {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return $query['q'] === str_repeat('è', 100);
        });
    }

    public function test_search_respects_the_instance_limit(): void
    {
        config(['comelo.off_searches_per_minute' => 8]);
        Http::fake([self::SEARCH => $this->hits()]);

        foreach (range(1, 8) as $i) {
            $this->client()->search('pesto '.$i, 'it');
        }

        try {
            $this->client()->search('pesto 9', 'it');
            $this->fail('The ninth search in the minute was sent.');
        } catch (OpenFoodFactsUnavailable) {
            Http::assertSentCount(8);
        }

        $this->travel(61)->seconds();
        $this->client()->search('pesto 9', 'it');
        Http::assertSentCount(9);
    }

    public function test_search_results_are_cached_by_terms_and_locale(): void
    {
        Http::fake([self::SEARCH => $this->hits()]);

        $first = $this->client()->search('Pesto  Genovese', 'it');
        $second = $this->client()->search(' pesto genovese ', 'it');

        $this->assertSame($first, $second);
        Http::assertSentCount(1);

        $this->client()->search('pesto genovese', 'en');
        Http::assertSentCount(2);
        Http::assertSent(function (Request $request): bool {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return $query['langs'] === 'en' && str_contains($query['fields'], 'product_name_en');
        });
    }

    public function test_search_limit_is_separate_from_product_reads(): void
    {
        config(['comelo.off_searches_per_minute' => 1, 'comelo.off_requests_per_minute' => 1]);
        Http::fake([
            self::SEARCH => $this->hits(),
            self::PRODUCT => Http::response(['status' => 0], 404),
        ]);

        $this->client()->product('8076809513753');
        $this->assertNotSame([], $this->client()->search('pesto', 'it'));

        try {
            $this->client()->product('8000000000001');
            $this->fail('The product read went past its own limit.');
        } catch (OpenFoodFactsUnavailable) {
        }

        try {
            $this->client()->search('spaghetti', 'it');
            $this->fail('The search went past its own limit.');
        } catch (OpenFoodFactsUnavailable) {
        }

        Http::assertSentCount(2);
    }

    public function test_an_unanswered_search_is_unavailable_and_not_cached(): void
    {
        Http::fakeSequence(self::SEARCH)->push('oops', 503)->push(['hits' => []]);

        try {
            $this->client()->search('pesto', 'it');
            $this->fail('A 503 was taken as an answer.');
        } catch (OpenFoodFactsUnavailable) {
        }

        $this->assertSame([], $this->client()->search('pesto', 'it'));
        Http::assertSentCount(2);
    }

    private function offProduct(string $barcode = '8076809513753'): OffProduct
    {
        return OffProduct::create([
            'barcode' => $barcode,
            'found' => true,
            'data' => ['product_name' => 'Pesto', 'product_name_it' => 'Pesto alla genovese', 'brands' => 'barilla', 'quantity' => '190 g'],
            'fetched_at' => now(),
        ]);
    }

    public function test_search_shows_corrected_brand(): void
    {
        Http::fake([self::SEARCH => $this->hits()]);
        (new OffCorrections)->correct($this->offProduct(), 'brands', 'Milbona', User::factory()->create());

        $results = $this->client()->search('pesto', 'it');

        $this->assertSame('Milbona', $results[0]['brand']);
        $this->assertSame('Pesto alla genovese', $results[0]['name']);
        $this->assertSame('190 g', $results[0]['quantity']);
        $this->assertSame('Barilla, Academia Barilla', $results[1]['brand']);
    }

    public function test_cached_search_shows_a_later_correction(): void
    {
        Http::fake([self::SEARCH => $this->hits()]);
        $product = $this->offProduct();

        $this->assertSame('barilla', $this->client()->search('pesto', 'it')[0]['brand']);

        (new OffCorrections)->correct($product, 'brands', 'Milbona', User::factory()->create());

        $this->assertSame('Milbona', $this->client()->search('pesto', 'it')[0]['brand']);
        Http::assertSentCount(1);
    }

    public function test_uncorrected_fields_keep_the_search_values(): void
    {
        Http::fake([self::SEARCH => $this->hits()]);
        (new OffCorrections)->correct($this->offProduct(), 'quantity', null, User::factory()->create());

        $result = $this->client()->search('pesto', 'it')[0];

        $this->assertSame('Pesto alla genovese', $result['name']);
        $this->assertSame('barilla', $result['brand']);
        $this->assertSame('jar', $result['shape']);
        $this->assertNull($result['quantity']);
    }

    public function test_a_corrected_name_replaces_the_result_name(): void
    {
        Http::fake([self::SEARCH => $this->hits()]);
        (new OffCorrections)->correct($this->offProduct(), 'product_name_it', 'Pesto basilico', User::factory()->create());

        $this->assertSame('Pesto basilico', $this->client()->search('pesto', 'it')[0]['name']);
    }

    public function test_search_without_corrections_makes_one_query(): void
    {
        Http::fake([self::SEARCH => $this->hits()]);
        $this->offProduct();
        $this->offProduct('0000076808005');

        DB::enableQueryLog();
        $this->client()->search('pesto', 'it');
        $queries = array_filter(DB::getQueryLog(), fn (array $q): bool => str_contains($q['query'], 'off_products'));

        $this->assertCount(1, $queries);
    }
}
