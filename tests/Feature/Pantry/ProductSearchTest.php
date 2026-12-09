<?php

namespace Tests\Feature\Pantry;

use App\Domain\Pantry\ProductSearch;
use App\Domain\Pantry\ProductSearchResult;
use App\Models\Household;
use App\Models\Item;
use App\Models\Place;
use App\Models\Product;
use App\Models\User;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class ProductSearchTest extends TestCase
{
    use RefreshDatabase;

    private const SEARCH = 'search.openfoodfacts.org/search*';

    private const PRODUCT = 'world.openfoodfacts.org/api/v2/product/*';

    private User $user;

    private Household $household;

    private Place $fridge;

    private Place $freezer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->household = Household::factory()->withOwner($this->user)->create(['last_seq' => 3]);
        // Created out of order: the first place is the one with the lowest position.
        $this->freezer = Place::factory()->create([
            'household_id' => $this->household->id, 'name' => 'Freezer', 'type' => 'freezer', 'position' => 1,
        ]);
        $this->fridge = Place::factory()->create([
            'household_id' => $this->household->id, 'name' => 'Fridge', 'type' => 'fridge', 'position' => 0,
        ]);
    }

    private function product(array $attributes): Product
    {
        return Product::factory()->create($attributes + [
            'household_id' => $this->household->id, 'barcode' => null, 'brand' => null, 'shape' => null, 'off_shape' => null,
        ]);
    }

    private function item(Product $product, Place $place, string $createdAt, array $attributes = []): Item
    {
        return Item::factory()->create($attributes + [
            'household_id' => $this->household->id,
            'product_id' => $product->id,
            'place_id' => $place->id,
            'count' => 1,
            'expiry_date' => null,
            'expiry_month_only' => false,
            'opened_on' => null,
            'closed_at' => null,
            'created_at' => $createdAt,
        ]);
    }

    private function hits(): PromiseInterface
    {
        return Http::response(['hits' => [[
            'code' => '8076809513753',
            'product_name' => 'Pesto alla genovese',
            'brands' => ['xx:barilla'],
            'quantity' => '190 g',
            'packagings' => [['shape' => 'en:jar']],
        ]]]);
    }

    private function find(string $text, ?User $user = null): ProductSearchResult
    {
        return app(ProductSearch::class)->find($this->household, $user ?? $this->user, $text);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function catalogue(string $text): array
    {
        return app(ProductSearch::class)->catalogue($this->household, $text)->catalog;
    }

    public function test_catalog_results_come_before_off_results(): void
    {
        Http::fake([self::SEARCH => $this->hits()]);
        $mine = $this->product(['name' => 'Pesto di casa', 'shape' => 'jar']);
        $this->product(['name' => 'Milk']);
        // Found by brand too.
        $this->product(['name' => 'Trofie', 'brand' => 'Pesto & co']);

        $result = $this->find('pesto');

        $this->assertSame(['Pesto di casa', 'Trofie'], array_column($result->catalog, 'name'));
        $this->assertSame($mine->id, $result->catalog[0]['product_id']);
        $this->assertSame('jar', $result->catalog[0]['shape']);
        $this->assertSame(['Pesto alla genovese'], array_column($result->off, 'name'));
        $this->assertFalse($result->offUnavailable);

        $this->actingAs($this->user);
        Livewire::test('pantry.add-product', ['householdId' => $this->household->id])
            ->call('openForm')
            ->set('query', 'pesto')
            ->call('searchExternal')
            ->assertSeeInOrder(['Pesto di casa', 'Trofie', 'Data from Open Food Facts (ODbL)', 'Pesto alla genovese', 'New product']);
    }

    public function test_the_catalogue_alone_asks_nothing_of_open_food_facts(): void
    {
        Http::fake();
        $this->product(['name' => 'Pesto di casa']);

        $byName = app(ProductSearch::class)->catalogue($this->household, 'pesto');
        $byCode = app(ProductSearch::class)->catalogue($this->household, '8076809513753');

        $this->assertSame(['Pesto di casa'], array_column($byName->catalog, 'name'));
        $this->assertFalse($byName->external);
        $this->assertSame([], $byName->off);
        $this->assertSame('8076809513753', $byCode->typedBarcode);
        $this->assertNull($byCode->barcode);
        $this->assertNull($byCode->barcodeProblem);
        Http::assertNothingSent();

        $this->assertTrue($this->find('pesto')->external);
    }

    public function test_a_request_that_asked_nothing_of_open_food_facts_is_not_external(): void
    {
        Http::fake();

        $this->assertFalse($this->find('pe')->external);
        $this->assertFalse($this->find('12345')->external);
        $this->assertFalse($this->find('2012345678906')->external);
        Http::assertNothingSent();
    }

    public function test_catalog_suggests_the_place_of_the_latest_item(): void
    {
        Http::fake();
        $peas = $this->product(['name' => 'Peas']);
        $this->item($peas, $this->fridge, '2026-11-01 10:00:00');
        // The latest one, even if used up.
        $this->item($peas, $this->freezer, '2026-11-20 10:00:00', ['count' => 0, 'closed_at' => '2026-11-25 10:00:00']);
        $this->product(['name' => 'Pea soup']);

        $result = $this->find('pe');

        $places = array_column($result->catalog, 'place_id', 'name');
        $this->assertSame($this->freezer->id, $places['Peas']);
        $this->assertSame($this->fridge->id, $places['Pea soup']);
        Http::assertNothingSent();
    }

    public function test_a_deleted_place_is_not_suggested(): void
    {
        $peas = $this->product(['name' => 'Peas']);
        $this->item($peas, $this->freezer, '2026-11-20 10:00:00', ['count' => 0, 'closed_at' => '2026-11-25 10:00:00']);
        $this->freezer->delete();

        $this->assertSame($this->fridge->id, $this->find('pe')->catalog[0]['place_id']);
    }

    public function test_like_wildcards_are_taken_literally(): void
    {
        $this->product(['name' => 'Milk']);
        $this->product(['name' => '100% juice']);

        $this->assertSame(['100% juice'], array_column($this->find('%')->catalog, 'name'));
        $this->assertSame([], $this->find('_')->catalog);
    }

    public function test_the_search_ignores_the_case_of_accented_letters(): void
    {
        $this->product(['name' => 'Èvian']);
        $this->product(['name' => 'Water', 'brand' => 'ÖLIVE']);
        $this->product(['name' => 'Ölive oil']);
        $this->product(['name' => 'Milk']);

        $this->assertSame(['Èvian'], array_column($this->catalogue('èvian'), 'name'));
        $this->assertSame(['Èvian'], array_column($this->catalogue('ÈV'), 'name'));
        // The order of equal names follows the collation of each database.
        $this->assertEqualsCanonicalizing(['Water', 'Ölive oil'], array_column($this->catalogue('öl'), 'name'));
        $this->assertSame(['Milk'], array_column($this->catalogue('MILK'), 'name'));
    }

    public function test_other_households_products_are_not_found(): void
    {
        $other = Household::factory()->create();
        Product::factory()->create(['household_id' => $other->id, 'name' => 'Pesto', 'barcode' => null]);

        $this->assertSame([], $this->find('pe')->catalog);
    }

    public function test_valid_barcode_uses_lookup(): void
    {
        Http::fake([self::PRODUCT => Http::response(['status' => 1, 'product' => [
            'code' => '8076809513753',
            'product_name' => 'Pesto alla genovese',
            'brands' => 'Barilla',
            'quantity' => '190 g',
            'packagings' => [['shape' => 'en:jar']],
            'categories_tags' => ['en:sauces'],
        ]])]);

        $result = $this->find(' 8076809513753 ');

        $this->assertSame([
            'barcode' => '8076809513753', 'name' => 'Pesto alla genovese', 'brand' => 'Barilla', 'quantity' => '190 g', 'shape' => 'jar',
        ], $result->barcode);
        $this->assertNull($result->barcodeProblem);
        $this->assertSame([], $result->off);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'world.openfoodfacts.org/api/v2/product/8076809513753'));
    }

    public function test_a_barcode_in_the_catalog_is_not_looked_up(): void
    {
        Http::fake();
        $this->product(['name' => 'Pesto', 'barcode' => '8076809513753']);

        $result = $this->find('8076809513753');

        $this->assertSame(['Pesto'], array_column($result->catalog, 'name'));
        $this->assertNull($result->barcode);
        Http::assertNothingSent();
    }

    public function test_unknown_and_restricted_barcodes_say_so(): void
    {
        Http::fake([self::PRODUCT => Http::response(['status' => 0], 404)]);

        $this->assertSame('not_found', $this->find('8000000000001')->barcodeProblem);
        $this->assertSame('restricted', $this->find('2012345678909')->barcodeProblem);
        Http::assertSentCount(1);
    }

    public function test_the_catalogue_match_ignores_case_in_name_and_brand(): void
    {
        Http::fake();
        $this->product(['name' => 'Whole MILK', 'brand' => null]);
        $this->product(['name' => 'Cereal', 'brand' => 'Barilla']);

        $this->assertSame(['Whole MILK'], array_column($this->find('mi')->catalog, 'name'));
        $this->assertSame(['Whole MILK'], array_column($this->find('MILK')->catalog, 'name'));
        $this->assertSame(['Cereal'], array_column($this->find('BARI')->catalog, 'name'));
    }

    public function test_a_looked_up_barcode_counts_as_an_open_food_facts_search(): void
    {
        Http::fake([self::PRODUCT => Http::response(['status' => 0], 404)]);

        $result = $this->find('8000000000001');

        $this->assertSame('not_found', $result->barcodeProblem);
        $this->assertTrue($result->external);
        Http::assertSentCount(1);
    }

    public function test_off_is_not_asked_below_three_characters(): void
    {
        Http::fake([self::SEARCH => $this->hits()]);
        $this->product(['name' => 'Pesto di casa']);

        $result = $this->find('pe');

        $this->assertSame(['Pesto di casa'], array_column($result->catalog, 'name'));
        $this->assertSame([], $result->off);
        $this->assertFalse($result->offUnavailable);
        Http::assertNothingSent();

        // Digits are a code being typed, not a name.
        $this->find('80768');
        Http::assertNothingSent();
    }

    public function test_off_search_falls_back_to_catalog_when_limited_or_down(): void
    {
        $this->product(['name' => 'Pesto di casa']);
        Http::fake([self::SEARCH => Http::response('down', 503)]);

        $down = $this->find('pesto');

        $this->assertTrue($down->offUnavailable);
        $this->assertSame([], $down->off);
        $this->assertSame(['Pesto di casa'], array_column($down->catalog, 'name'));
        Http::assertSentCount(1);

        config(['comelo.off_searches_per_minute' => 0]);
        $limited = $this->find('pesto di');

        $this->assertTrue($limited->offUnavailable);
        $this->assertSame(['Pesto di casa'], array_column($limited->catalog, 'name'));
        Http::assertSentCount(1);

        $this->actingAs($this->user);
        Livewire::test('pantry.add-product', ['householdId' => $this->household->id])
            ->call('openForm')
            ->set('query', 'pesto di c')
            ->call('searchExternal')
            ->assertSee('Pesto di casa')
            ->assertSee('Open Food Facts cannot be searched right now: only your products are shown.')
            ->assertSee('New product');
    }

    public function test_web_barcode_lookups_are_limited_per_user(): void
    {
        config(['comelo.off_requests_per_minute' => 100]);
        Http::fake([self::PRODUCT => Http::response(['status' => 0], 404)]);

        foreach (range(1, 30) as $i) {
            $this->assertSame('not_found', $this->find(sprintf('80000000000%02d', $i))->barcodeProblem);
        }

        $this->assertSame('limited', $this->find('8000000000031')->barcodeProblem);
        Http::assertSentCount(30);

        // Another person has their own limit.
        $other = User::factory()->create();
        $this->household->members()->attach($other->id, ['role' => 'member', 'joined_at' => now()]);
        $this->assertSame('not_found', $this->find('8000000000032', $other)->barcodeProblem);

        $this->actingAs($this->user);
        Livewire::test('pantry.add-product', ['householdId' => $this->household->id])
            ->call('openForm')
            ->set('query', '8000000000033')
            ->call('searchExternal')
            ->assertSee('Too many barcode searches: try again in a minute.');
    }
}
