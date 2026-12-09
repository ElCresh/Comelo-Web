<?php

namespace Tests\Feature\Pantry;

use App\Domain\OpenFoodFacts\CompleteProducts;
use App\Models\Household;
use App\Models\Item;
use App\Models\Operation;
use App\Models\Place;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class AddProductTest extends TestCase
{
    use RefreshDatabase;

    private const SEARCH = 'search.openfoodfacts.org/search*';

    private const PRODUCT = 'world.openfoodfacts.org/api/v2/product/*';

    private User $user;

    private Household $household;

    private Place $fridge;

    private Place $pantry;

    private Product $milk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 12, 6)->setTime(10, 0));

        $this->user = User::factory()->create();
        $this->household = Household::factory()->withOwner($this->user)->create(['last_seq' => 5]);
        $this->fridge = Place::factory()->create([
            'household_id' => $this->household->id, 'name' => 'Fridge', 'type' => 'fridge', 'position' => 0,
        ]);
        $this->pantry = Place::factory()->create([
            'household_id' => $this->household->id, 'name' => 'Cupboard', 'type' => 'pantry', 'position' => 1,
        ]);
        $this->milk = Product::factory()->create([
            'household_id' => $this->household->id, 'name' => 'Milk', 'barcode' => null, 'brand' => null, 'shape' => 'carton',
        ]);
    }

    private function form(): Testable
    {
        $this->actingAs($this->user);

        return Livewire::test('pantry.add-product', ['householdId' => $this->household->id])->call('openForm');
    }

    /**
     * @return list<string>
     */
    private function operationTypes(): array
    {
        return Operation::where('household_id', $this->household->id)->orderBy('received_at')->orderBy('id')->pluck('type')->all();
    }

    public function test_the_page_has_an_add_product_button(): void
    {
        $this->actingAs($this->user)->get('/')->assertOk()
            ->assertSee('Add product')
            ->assertSee("\$dispatchTo('pantry.add-product', 'open-add-product')", false);
    }

    public function test_adding_a_catalog_product_sends_item_add(): void
    {
        Http::fake();

        $this->form()
            ->set('query', 'mi')
            ->call('choose', 'catalog', 0)
            ->assertSet('step', 'details')
            ->assertSet('count', 1)
            ->assertSet('placeId', $this->fridge->id)
            ->set('count', 2)
            ->set('expiryDate', '2026-12-20')
            ->set('placeId', $this->pantry->id)
            ->call('add')
            ->assertHasNoErrors()
            ->assertSet('open', false)
            ->assertDispatched('pantry-changed');

        $this->assertSame(['item.add'], $this->operationTypes());
        $item = Item::where('household_id', $this->household->id)->sole();
        $this->assertSame($this->milk->id, $item->product_id);
        $this->assertSame($this->pantry->id, $item->place_id);
        $this->assertSame(2, $item->count);
        $this->assertSame('2026-12-20', $item->expiry_date);
        $this->assertFalse($item->expiry_month_only);
        $this->assertSame(1, Product::where('household_id', $this->household->id)->count());
        Http::assertNothingSent();
    }

    public function test_adding_a_new_product_sends_product_create_and_item_add(): void
    {
        Http::fake([self::SEARCH => Http::response(['hits' => []])]);

        $this->form()
            ->set('query', 'Homemade jam')
            ->call('chooseNew')
            ->assertSet('name', 'Homemade jam')
            ->set('brand', 'Grandma')
            ->set('shape', 'jar')
            ->call('add')
            ->assertHasNoErrors()
            ->assertSet('open', false);

        $this->assertSame(['product.create', 'item.add'], $this->operationTypes());
        $product = Product::where('household_id', $this->household->id)->where('name', 'Homemade jam')->sole();
        $this->assertNull($product->barcode);
        $this->assertSame('Grandma', $product->brand);
        $this->assertSame('jar', $product->shape);
        $item = Item::where('product_id', $product->id)->sole();
        $this->assertSame(1, $item->count);
        $this->assertNull($item->expiry_date);
        $this->assertSame($this->fridge->id, $item->place_id);
    }

    public function test_a_new_product_needs_a_name(): void
    {
        $this->form()
            ->call('chooseNew')
            ->set('name', '  ')
            ->call('add')
            ->assertHasErrors('name')
            ->assertSet('open', true);

        $this->assertSame([], $this->operationTypes());
    }

    private function offProduct(string $quantity = '190 g'): array
    {
        return [
            self::SEARCH => Http::response(['hits' => [[
                'code' => '8076809513753',
                'product_name' => 'Pesto alla genovese',
                'brands' => ['xx:barilla'],
                'quantity' => $quantity,
                'packagings' => [['shape' => 'en:jar']],
            ]]]),
            self::PRODUCT => Http::response(['status' => 1, 'product' => [
                'code' => '8076809513753',
                'product_name' => 'Pesto alla genovese',
                'brands' => 'Barilla',
                'quantity' => $quantity,
                'packagings' => [['shape' => 'en:jar']],
            ]]),
        ];
    }

    public function test_adding_from_off_creates_the_product_with_barcode_and_starts_completion(): void
    {
        // The queue runs the completion at once (sync): it fills off_shape from the product read.
        Http::fake($this->offProduct());

        $this->form()
            ->set('query', 'pesto')
            ->call('searchExternal')
            ->assertSee('Pesto alla genovese')
            ->call('choose', 'off', 0)
            ->assertSet('step', 'details')
            ->assertSet('shape', '')
            ->call('add')
            ->assertHasNoErrors()
            ->assertSet('open', false);

        $this->assertSame(['product.create', 'item.add'], $this->operationTypes());
        $create = Operation::where('household_id', $this->household->id)->where('type', 'product.create')->sole();
        $this->assertObjectNotHasProperty('shape', $create->data);
        $product = Product::where('household_id', $this->household->id)->where('barcode', '8076809513753')->sole();
        $this->assertSame('Pesto alla genovese', $product->name);
        $this->assertSame('barilla', $product->brand);
        $this->assertSame('190 g', $product->package_description);
        $this->assertNull($product->shape);
        $this->assertSame('jar', $product->off_shape);
        $this->assertNotNull($product->off_completed_at);
        $this->assertSame(1, Item::where('product_id', $product->id)->sole()->count);
    }

    public function test_adding_from_off_queues_the_completion(): void
    {
        Queue::fake();
        Http::fake($this->offProduct());

        $this->form()->set('query', 'pesto')->call('searchExternal')->call('choose', 'off', 0)->call('add')->assertHasNoErrors();

        Queue::assertPushed(CompleteProducts::class, fn (CompleteProducts $job): bool => $job->householdId === $this->household->id);
    }

    public function test_a_shape_picked_for_an_off_product_is_sent(): void
    {
        Queue::fake();
        Http::fake($this->offProduct());

        $this->form()
            ->set('query', 'pesto')
            ->call('searchExternal')
            ->call('choose', 'off', 0)
            ->set('shape', 'bottle')
            ->call('add')
            ->assertHasNoErrors();

        $this->assertSame('bottle', Product::where('barcode', '8076809513753')->sole()->shape);
    }

    public function test_adding_from_a_typed_barcode_creates_the_product(): void
    {
        Http::fake($this->offProduct());

        $this->form()
            ->set('query', '8076809513753')
            ->assertDontSee('Pesto alla genovese')
            ->assertSee('Search Open Food Facts')
            ->call('searchExternal')
            ->assertSee('Pesto alla genovese')
            ->call('choose', 'barcode', 0)
            ->call('add')
            ->assertHasNoErrors();

        $product = Product::where('household_id', $this->household->id)->where('barcode', '8076809513753')->sole();
        $this->assertSame('Barilla', $product->brand);
        $this->assertNull($product->shape);
        $this->assertSame('jar', $product->off_shape);
    }

    public function test_an_unknown_barcode_proposes_a_new_product_with_it(): void
    {
        Queue::fake();
        Http::fake([self::PRODUCT => Http::response(['status' => 0], 404)]);

        $this->form()
            ->set('query', '8000000000001')
            ->call('searchExternal')
            ->assertSee('Open Food Facts does not know this barcode.')
            ->call('chooseNew')
            ->assertSet('name', '')
            ->set('name', 'Local cheese')
            ->call('add')
            ->assertHasNoErrors();

        $this->assertSame('8000000000001', Product::where('name', 'Local cheese')->sole()->barcode);
    }

    public function test_typing_alone_asks_nothing_of_open_food_facts(): void
    {
        Http::fake();

        $this->form()
            ->set('query', 'pes')
            ->set('query', 'pesto genovese')
            ->assertSee('Search Open Food Facts')
            ->assertDontSee('Data from Open Food Facts (ODbL)')
            ->set('query', '80768095')
            ->set('query', '807680951375')
            ->set('query', '8076809513753')
            ->assertDontSee('Open Food Facts does not know this barcode.');

        Http::assertNothingSent();
    }

    public function test_enter_in_the_field_searches_open_food_facts(): void
    {
        $this->form()->assertSeeHtml('wire:keydown.enter.prevent="searchExternal"')
            ->assertSeeHtml('wire:model.live.debounce.250ms="query"');
    }

    public function test_each_step_focuses_its_first_field(): void
    {
        $this->form()
            ->assertSeeHtml('x-init="$el.focus()"')
            ->call('chooseNew')
            ->assertSeeHtml('id="add-product-name"')
            ->assertSeeHtml('autofocus');

        $html = $this->form()->call('chooseNew')->html();
        $this->assertMatchesRegularExpression('/<input[^>]*id="add-product-name"[^>]*autofocus/s', $html);
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*id="add-product-count"[^>]*autofocus/s', $html);
    }

    public function test_changing_the_text_hides_the_open_food_facts_results(): void
    {
        Http::fake($this->offProduct());

        $this->form()
            ->set('query', 'pesto')
            ->call('searchExternal')
            ->assertSee('Pesto alla genovese')
            ->set('query', 'pesto rosso')
            ->assertDontSee('Pesto alla genovese')
            ->assertDontSee('Data from Open Food Facts (ODbL)')
            ->assertSee('Search Open Food Facts')
            ->call('choose', 'off', 0)
            ->assertSet('step', 'search');

        Http::assertSentCount(1);
    }

    public function test_month_only_and_no_expiry_are_accepted(): void
    {
        $this->form()
            ->set('query', 'mi')
            ->call('choose', 'catalog', 0)
            ->set('expiryDate', '2027-03-15')
            ->set('expiryMonthOnly', true)
            ->call('add')
            ->assertHasNoErrors();

        $this->form()
            ->set('query', 'mi')
            ->call('choose', 'catalog', 0)
            ->set('expiryDate', '')
            ->call('add')
            ->assertHasNoErrors();

        $items = Item::where('product_id', $this->milk->id)->get()->sortBy(fn (Item $item): string => (string) $item->expiry_date)->values();
        $this->assertCount(2, $items);
        $this->assertNull($items[0]->expiry_date);
        $this->assertFalse($items[0]->expiry_month_only);
        $this->assertSame('2027-03-01', $items[1]->expiry_date);
        $this->assertTrue($items[1]->expiry_month_only);
    }

    public function test_month_only_without_a_date_is_shown_on_the_expiry(): void
    {
        $this->form()
            ->set('query', 'mi')
            ->call('choose', 'catalog', 0)
            ->set('expiryDate', '')
            ->set('expiryMonthOnly', true)
            ->call('add')
            ->assertHasErrors('expiryDate')
            ->assertSet('open', true);

        $this->assertSame([], $this->operationTypes());
    }

    public function test_tampered_values_are_errors_not_failures(): void
    {
        $this->form()
            ->set('query', ['milk'])
            ->assertOk()
            ->set('query', 'mi')
            ->call('choose', 'catalog', 0)
            ->set('count', ['2'])
            ->set('expiryDate', ['2026-12-20'])
            ->call('add')
            ->assertOk()
            ->assertHasErrors('count');

        $this->assertSame([], $this->operationTypes());
    }

    public function test_off_attribution_is_shown_next_to_off_results(): void
    {
        Http::fake([self::SEARCH => Http::response(['hits' => [[
            'code' => '8076809513753', 'product_name' => 'Pesto alla genovese',
        ]]])]);

        $this->form()
            ->set('query', 'pesto')
            ->call('searchExternal')
            ->assertSeeInOrder(['Data from Open Food Facts (ODbL)', 'Pesto alla genovese'])
            ->assertSeeHtml('href="https://world.openfoodfacts.org"')
            ->assertSeeHtml('href="https://opendatacommons.org/licenses/odbl/1-0/"');

        // No OFF results, no attribution.
        $this->form()
            ->set('query', 'mi')
            ->assertDontSee('Data from Open Food Facts (ODbL)');
    }

    public function test_other_households_cannot_be_used(): void
    {
        $stranger = User::factory()->create();
        $this->actingAs($stranger);

        Livewire::test('pantry.add-product', ['householdId' => $this->household->id])
            ->call('openForm')
            ->set('query', 'milk')
            ->assertDontSee('Milk')
            ->call('choose', 'catalog', 0)
            ->call('add');

        $this->assertSame([], $this->operationTypes());
    }

    private function yogurt(): Product
    {
        return Product::factory()->create([
            'household_id' => $this->household->id, 'name' => 'Yogurt', 'barcode' => null, 'shape' => 'jar',
            'package_description' => '4 x 125 g', 'units_per_package' => 4,
        ]);
    }

    public function test_a_4_piece_catalog_product_shows_both_counters_and_the_total(): void
    {
        $yogurt = $this->yogurt();
        Http::fake();

        $this->form()
            ->set('query', 'Yogurt')
            ->call('choose', 'catalog', 0)
            ->assertSet('step', 'details')
            ->assertSet('showUnits', true)
            ->assertSet('unitsPerPackage', 4)
            ->assertSee('Packs')
            ->assertSee('Jars in each')
            ->assertDontSee('How many packs')
            ->assertDontSee('Is it a multipack?')
            ->assertDontSee('of 99')
            ->set('count', 2)
            ->assertSeeHtml('data-test="add-total"')
            ->assertSee('Adds 8 jars of 125 g')
            ->call('add')
            ->assertHasNoErrors()
            ->assertSet('open', false);

        $this->assertSame(['item.add'], $this->operationTypes());
        $operation = Operation::where('household_id', $this->household->id)->sole();
        $this->assertSame(8, $operation->data->count);
        $this->assertTrue($operation->data->counts_pieces);
        $item = Item::where('product_id', $yogurt->id)->sole();
        $this->assertSame(8, $item->count);
        $this->assertTrue($item->counts_pieces);
    }

    public function test_the_total_leaves_out_an_unknown_quantity(): void
    {
        Product::factory()->create([
            'household_id' => $this->household->id, 'name' => 'Beer', 'barcode' => null, 'shape' => 'bottle',
            'package_description' => null, 'units_per_package' => 6,
        ]);

        $html = $this->form()->set('query', 'Beer')->call('choose', 'catalog', 0)->set('count', 1)->html();

        $this->assertMatchesRegularExpression('/data-test="add-total"[^>]*>\s*Adds 6 bottles\s*</', $html);
    }

    public function test_changing_the_pieces_of_a_catalog_product_updates_it_first(): void
    {
        $yogurt = $this->yogurt();
        Http::fake();

        $this->form()
            ->set('query', 'Yogurt')
            ->call('choose', 'catalog', 0)
            ->set('unitsPerPackage', 6)
            ->assertSet('unitsTouched', true)
            ->assertSee('Adds 6 jars of 125 g')
            ->call('add')
            ->assertHasNoErrors()
            ->assertSet('open', false);

        $this->assertSame(['product.update', 'item.add'], $this->operationTypes());
        $update = Operation::where('household_id', $this->household->id)->where('type', 'product.update')->sole();
        $this->assertSame($yogurt->id, $update->data->product_id);
        $this->assertSame(6, $update->data->units_per_package);
        $add = Operation::where('household_id', $this->household->id)->where('type', 'item.add')->sole();
        $this->assertSame(6, $add->data->count);
        $this->assertTrue($add->data->counts_pieces);
        $this->assertSame(6, $yogurt->fresh()->units_per_package);
    }

    public function test_pieces_put_back_as_they_were_leave_the_product_alone(): void
    {
        $yogurt = $this->yogurt();
        Http::fake();

        $this->form()
            ->set('query', 'Yogurt')
            ->call('choose', 'catalog', 0)
            ->set('unitsPerPackage', 5)
            ->set('unitsPerPackage', '4')
            ->call('add')
            ->assertHasNoErrors();

        $this->assertSame(['item.add'], $this->operationTypes());
        $this->assertSame(4, $yogurt->fresh()->units_per_package);
    }

    public function test_a_plain_product_offers_the_multipack_link(): void
    {
        Http::fake();

        $this->form()
            ->set('query', 'mi')
            ->call('choose', 'catalog', 0)
            ->assertSet('showUnits', false)
            ->assertSee('How many packs')
            ->assertSee('Is it a multipack?')
            ->assertSeeHtml('data-test="add-multipack"')
            ->assertSeeHtml('wire:click="showMultipack"')
            ->assertDontSee('in each')
            ->assertSeeHtml('data-test="add-total-live"')
            ->assertSeeHtml('aria-live="polite"')
            ->assertDontSeeHtml('data-test="add-total"')
            ->call('showMultipack')
            ->assertSet('showUnits', true)
            ->assertSet('unitsPerPackage', 1)
            ->assertSee('Packs')
            ->assertSee('Pieces in each')
            ->assertDontSee('How many packs')
            ->assertDontSee('Is it a multipack?')
            ->assertDontSeeHtml('data-test="add-total"')
            ->call('add')
            ->assertHasNoErrors()
            ->assertSet('open', false);

        $this->assertSame(['product.update', 'item.add'], $this->operationTypes());
        $update = Operation::where('household_id', $this->household->id)->where('type', 'product.update')->sole();
        $this->assertSame(1, $update->data->units_per_package);
        $add = Operation::where('household_id', $this->household->id)->where('type', 'item.add')->sole();
        $this->assertSame(1, $add->data->count);
        $this->assertObjectNotHasProperty('counts_pieces', $add->data);
        $this->assertSame(1, $this->milk->fresh()->units_per_package);
        $item = Item::where('product_id', $this->milk->id)->sole();
        $this->assertSame(1, $item->count);
        $this->assertFalse($item->counts_pieces);
    }

    public function test_a_multipack_opened_by_the_link_names_its_pieces_by_the_shape(): void
    {
        Http::fake();

        // The milk is a carton: its pieces are just pieces.
        $this->form()
            ->set('query', 'mi')
            ->call('choose', 'catalog', 0)
            ->call('showMultipack')
            ->set('unitsPerPackage', 2)
            ->assertSee('Adds 2 pieces')
            ->call('add')
            ->assertHasNoErrors();

        $this->assertSame(['product.update', 'item.add'], $this->operationTypes());
        $this->assertSame(2, $this->milk->fresh()->units_per_package);
        $item = Item::where('product_id', $this->milk->id)->sole();
        $this->assertSame(2, $item->count);
        $this->assertTrue($item->counts_pieces);
    }

    public function test_a_new_product_from_open_food_facts_starts_at_its_pieces(): void
    {
        Queue::fake();
        Http::fake($this->offProduct('4 x 125 g'));

        $this->form()
            ->set('query', 'pesto')
            ->call('searchExternal')
            ->call('choose', 'off', 0)
            ->assertSet('showUnits', true)
            ->assertSet('unitsPerPackage', 4)
            ->assertSee('Packs')
            ->assertSee('in each')
            ->assertDontSee('Is it a multipack?')
            ->set('shape', 'jar')
            ->set('count', 2)
            ->assertSee('Jars in each')
            ->assertSee('Adds 8 jars of 125 g')
            ->set('unitsPerPackage', 1)
            ->assertDontSeeHtml('data-test="add-total"')
            ->call('add')
            ->assertHasNoErrors()
            ->assertSet('open', false);

        $this->assertSame(['product.create', 'item.add'], $this->operationTypes());
        $create = Operation::where('household_id', $this->household->id)->where('type', 'product.create')->sole();
        $this->assertSame(1, $create->data->units_per_package);
        $add = Operation::where('household_id', $this->household->id)->where('type', 'item.add')->sole();
        $this->assertSame(2, $add->data->count);
        $item = Item::where('household_id', $this->household->id)->where('product_id', $create->data->product_id)->sole();
        $this->assertSame(2, $item->count);
        $this->assertFalse($item->counts_pieces);
        $this->assertSame(1, Product::find($create->data->product_id)->units_per_package);
    }

    public function test_a_new_product_typed_by_hand_sends_the_pieces_only_when_asked(): void
    {
        Http::fake([self::SEARCH => Http::response(['hits' => []])]);

        $this->form()
            ->set('query', 'Homemade jam')
            ->call('chooseNew')
            ->assertSet('showUnits', false)
            ->assertSee('Is it a multipack?')
            ->set('shape', 'jar')
            ->call('showMultipack')
            ->set('unitsPerPackage', 3)
            ->set('count', 2)
            ->assertSee('Adds 6 jars')
            ->call('add')
            ->assertHasNoErrors();

        $create = Operation::where('household_id', $this->household->id)->where('type', 'product.create')->sole();
        $this->assertSame(3, $create->data->units_per_package);
        $item = Item::where('product_id', $create->data->product_id)->sole();
        $this->assertSame(6, $item->count);
        $this->assertTrue($item->counts_pieces);
    }

    public function test_a_corrected_number_of_pieces_is_sent_and_multiplies_the_count(): void
    {
        Queue::fake();
        Http::fake($this->offProduct('4 x 125 g'));

        $this->form()
            ->set('query', 'pesto')
            ->call('searchExternal')
            ->call('choose', 'off', 0)
            ->set('unitsPerPackage', 6)
            ->set('count', 2)
            ->call('add')
            ->assertHasNoErrors();

        $product = Product::where('household_id', $this->household->id)->where('barcode', '8076809513753')->sole();
        $this->assertSame(6, $product->units_per_package);
        $item = Item::where('product_id', $product->id)->sole();
        $this->assertSame(12, $item->count);
        $this->assertTrue($item->counts_pieces);
    }

    public function test_tampered_pieces_are_a_field_error(): void
    {
        Queue::fake();
        Http::fake($this->offProduct('4 x 125 g'));
        $this->yogurt();

        foreach ([0, 100, 'abc', '', ['4']] as $value) {
            $this->form()
                ->set('query', 'pesto')
                ->call('searchExternal')
                ->call('choose', 'off', 0)
                ->set('unitsPerPackage', $value)
                ->call('add')
                ->assertOk()
                ->assertHasErrors('unitsPerPackage')
                ->assertSee('From 1 to 99.')
                ->assertSet('open', true);

            $this->form()
                ->set('query', 'Yogurt')
                ->call('choose', 'catalog', 0)
                ->set('unitsPerPackage', $value)
                ->call('add')
                ->assertOk()
                ->assertHasErrors('unitsPerPackage')
                ->assertSet('open', true);
        }

        $this->assertSame([], $this->operationTypes());
    }

    public function test_the_second_counter_is_opened_only_by_the_link(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->form()->set('query', 'mi')->call('choose', 'catalog', 0)->set('showUnits', true);
    }

    public function test_the_counters_read_in_italian(): void
    {
        $this->yogurt();
        app()->setLocale('it');

        $this->form()
            ->set('query', 'Yogurt')
            ->call('choose', 'catalog', 0)
            ->set('count', 2)
            ->assertSee('Confezioni')
            ->assertSee('Vasetti in ognuna')
            ->assertSee('Entrano 8 vasetti da 125 g');

        $this->form()
            ->set('query', 'mi')
            ->call('choose', 'catalog', 0)
            ->assertSee('Quante confezioni')
            ->assertSee('È una confezione multipla?')
            ->call('showMultipack')
            ->assertSee('Pezzi in ognuna');
    }

    public function test_a_product_with_null_or_1_pieces_adds_packages_as_before(): void
    {
        Http::fake($this->offProduct('190 g'));

        // Catalogue product without a decision (null) and one with an explicit 1.
        $this->form()->set('query', 'mi')->call('choose', 'catalog', 0)->set('count', 3)
            ->assertDontSee('in each')
            ->assertDontSeeHtml('data-test="add-total"')
            ->call('add')->assertHasNoErrors();

        $one = Product::factory()->create([
            'household_id' => $this->household->id, 'name' => 'Rice', 'barcode' => null, 'shape' => 'bag', 'units_per_package' => 1,
        ]);
        $this->form()->set('query', 'Rice')->call('choose', 'catalog', 0)
            ->assertSet('showUnits', false)
            ->assertSee('Is it a multipack?')
            ->set('count', 2)->call('add')->assertHasNoErrors();

        // A new product from Open Food Facts whose quantity has no "N x Q": no counter, nothing sent.
        $this->form()->set('query', 'pesto')->call('searchExternal')->call('choose', 'off', 0)
            ->assertSet('showUnits', false)
            ->assertDontSee('in each')
            ->call('add')->assertHasNoErrors();

        $this->assertSame(['item.add', 'item.add', 'product.create', 'item.add'], $this->operationTypes());
        $milk = Item::where('product_id', $this->milk->id)->sole();
        $this->assertSame(3, $milk->count);
        $this->assertFalse($milk->counts_pieces);
        $rice = Item::where('product_id', $one->id)->sole();
        $this->assertSame(2, $rice->count);
        $this->assertFalse($rice->counts_pieces);
        $create = Operation::where('household_id', $this->household->id)->where('type', 'product.create')->sole();
        $this->assertObjectNotHasProperty('units_per_package', $create->data);
        $this->assertNull(Product::find($create->data->product_id)->units_per_package);
    }
}
