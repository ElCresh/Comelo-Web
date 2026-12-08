<?php

namespace Tests\Feature\Admin;

use App\Domain\OpenFoodFacts\CompleteProducts;
use App\Domain\OpenFoodFacts\OffCorrections;
use App\Filament\Resources\OffProducts\OffProductResource;
use App\Filament\Resources\OffProducts\Pages\ListOffProducts;
use App\Filament\Resources\OffProducts\Pages\ViewOffProduct;
use App\Models\Household;
use App\Models\OffProduct;
use App\Models\Product;
use App\Models\User;
use Filament\Actions\ActionGroup;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class OffProductsPageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($this->admin);
    }

    private function off(string $barcode, array $data = [], bool $found = true): OffProduct
    {
        return OffProduct::create([
            'barcode' => $barcode,
            'found' => $found,
            'data' => $found ? [
                'product_name_en' => 'Yoghurt',
                'brands' => 'LIDL',
                'quantity' => '500 g',
                ...$data,
            ] : null,
            'fetched_at' => now()->subDay(),
        ]);
    }

    public function test_non_admin_gets_404_on_the_page(): void
    {
        auth()->logout();

        $this->actingAs(User::factory()->create())->get('/admin/off-products')->assertNotFound();
    }

    public function test_admin_opens_the_list(): void
    {
        $this->get('/admin/off-products')->assertOk();
    }

    public function test_list_shows_effective_values_and_signs(): void
    {
        $plain = $this->off('8076809513753');
        $corrected = $this->off('5449000000996');
        (new OffCorrections)->correct($corrected, 'brands', 'Milbona', $this->admin);

        Livewire::test(ListOffProducts::class)
            ->assertCanSeeTableRecords([$plain, $corrected])
            ->assertTableColumnStateSet('brand', 'LIDL', $plain)
            ->assertTableColumnStateSet('brand', 'Milbona', $corrected)
            ->assertTableColumnStateSet('name', 'Yoghurt', $plain)
            ->assertTableColumnStateSet('quantity', '500 g', $plain)
            ->assertTableColumnStateSet('marks', null, $plain)
            ->assertTableColumnStateSet('marks', ['corrected'], $corrected);
    }

    public function test_list_signs_off_changed_and_ratified(): void
    {
        $product = $this->off('8076809513753');
        $corrections = new OffCorrections;
        $corrections->correct($product, 'brands', 'Milbona', $this->admin);
        $corrections->ratify($product, $this->admin);
        $product->data = [...$product->data, 'brands' => 'Lidl Italia'];
        $product->save();

        Livewire::test(ListOffProducts::class)
            ->assertTableColumnStateSet('marks', ['corrected', 'off_changed', 'ratified'], $product)
            ->assertSeeHtml('OFF changed')
            ->assertSeeHtml('Ratified');
    }

    public function test_search_by_code_name_and_brand(): void
    {
        $yoghurt = $this->off('8076809513753');
        $pasta = $this->off('5449000000996', ['product_name_en' => 'Spaghetti', 'brands' => 'Barilla']);
        $unknown = $this->off('4006381333931', found: false);
        (new OffCorrections)->correct($pasta, 'brands', 'Voiello', $this->admin);

        Livewire::test(ListOffProducts::class)
            ->searchTable('8076809')->assertCanSeeTableRecords([$yoghurt])->assertCanNotSeeTableRecords([$pasta, $unknown])
            ->searchTable('spaghetti')->assertCanSeeTableRecords([$pasta])->assertCanNotSeeTableRecords([$yoghurt])
            ->searchTable('lidl')->assertCanSeeTableRecords([$yoghurt])->assertCanNotSeeTableRecords([$pasta])
            ->searchTable('voiello')->assertCanSeeTableRecords([$pasta])->assertCanNotSeeTableRecords([$yoghurt]);
    }

    public function test_filters(): void
    {
        $plain = $this->off('8076809513753');
        $unknown = $this->off('4006381333931', found: false);
        $corrected = $this->off('5449000000996');
        $changed = $this->off('3017620422003');
        $ratified = $this->off('7622210449283');
        $corrections = new OffCorrections;
        $corrections->correct($corrected, 'brands', 'Milbona', $this->admin);
        $corrections->correct($changed, 'brands', 'Milbona', $this->admin);
        $changed->data = [...$changed->data, 'brands' => 'Lidl Italia'];
        $changed->save();
        $corrections->ratify($ratified, $this->admin);

        Livewire::test(ListOffProducts::class)
            ->filterTable('found')
            ->assertCanSeeTableRecords([$plain, $corrected, $changed, $ratified])->assertCanNotSeeTableRecords([$unknown])
            ->removeTableFilters()
            ->filterTable('not_found')
            ->assertCanSeeTableRecords([$unknown])->assertCanNotSeeTableRecords([$plain])
            ->removeTableFilters()
            ->filterTable('corrected')
            ->assertCanSeeTableRecords([$corrected, $changed])->assertCanNotSeeTableRecords([$plain, $unknown])
            ->removeTableFilters()
            ->filterTable('off_changed')
            ->assertCanSeeTableRecords([$changed])->assertCanNotSeeTableRecords([$corrected, $plain])
            ->removeTableFilters()
            ->filterTable('to_ratify')
            ->assertCanSeeTableRecords([$plain, $corrected, $changed])->assertCanNotSeeTableRecords([$ratified, $unknown]);
    }

    public function test_filter_pills_show_their_counts(): void
    {
        $this->off('8076809513753');
        $this->off('5449000000996');
        $this->off('4006381333931', found: false);
        (new OffCorrections)->correct(OffProduct::find('5449000000996'), 'brands', 'Milbona', $this->admin);

        $this->get('/admin/off-products')
            ->assertOk()
            ->assertSeeInOrder(['Found', '<small class="admin-count">2</small>'], false)
            ->assertSeeInOrder(['Not found', '<small class="admin-count">1</small>'], false)
            ->assertSeeInOrder(['Corrected', '<small class="admin-count">1</small>'], false)
            ->assertSeeInOrder(['OFF changed', '<small class="admin-count">0</small>'], false)
            ->assertSeeInOrder(['To ratify', '<small class="admin-count">2</small>'], false);
    }

    public function test_marks_are_text_badges(): void
    {
        $product = $this->off('8076809513753');
        $corrections = new OffCorrections;
        $corrections->correct($product, 'brands', 'Milbona', $this->admin);
        $product->data = [...$product->data, 'brands' => 'Lidl Italia'];
        $product->save();

        $this->get('/admin/off-products')
            ->assertOk()
            ->assertSee('fi-ta-cell-marks', false)
            ->assertSeeInOrder(['fi-ta-cell-marks', 'fi-badge', 'Corrected', 'fi-badge', 'OFF changed'], false);
    }

    public function test_row_actions_sit_on_the_row(): void
    {
        $this->off('8076809513753');

        $this->get('/admin/off-products')
            ->assertOk()
            ->assertSeeInOrder(['fi-ta-actions', 'Reload', 'Correct', 'Clear cache'], false);
        $this->assertNotContains(
            ActionGroup::class,
            array_map(fn (object $action): string => $action::class, OffProductResource::recordActions()),
        );
    }

    public function test_product_page_is_titled_with_the_name(): void
    {
        $named = $this->off('8076809513753', ['product_name_en' => 'Skyr natural']);
        $unnamed = $this->off('4006381333931', ['product_name_en' => null]);

        $this->get('/admin/off-products/8076809513753')
            ->assertOk()
            ->assertSeeInOrder(['fi-header-heading', 'Skyr natural'], false)
            ->assertSee('8076809513753');
        $this->get('/admin/off-products/4006381333931')
            ->assertOk()
            ->assertSeeInOrder(['fi-header-heading', '4006381333931'], false);

        $this->assertSame('Skyr natural', Livewire::test(ViewOffProduct::class, ['record' => $named->getRouteKey()])->instance()->getTitle());
        $this->assertSame('4006381333931', Livewire::test(ViewOffProduct::class, ['record' => $unnamed->getRouteKey()])->instance()->getTitle());
    }

    public function test_product_page_puts_the_headings_in_the_red_strip_and_the_main_action_in_wood(): void
    {
        $product = $this->off('8076809513753');
        (new OffCorrections)->correct($product, 'brands', 'Milbona', $this->admin);

        $this->get('/admin/off-products/8076809513753')
            ->assertOk()
            ->assertSeeInOrder(['admin-compare', '<thead>', 'Field', 'OFF value', 'Correction', '</thead>', 'Brand', 'LIDL', 'Milbona'], false)
            ->assertSee('admin-strike', false)
            ->assertSeeInOrder(['comelo-action-main', 'Correct…'], false);
    }

    public function test_view_shows_off_value_and_correction_side_by_side_with_the_link(): void
    {
        $product = $this->off('8076809513753');
        (new OffCorrections)->correct($product, 'brands', 'Milbona', $this->admin);

        Livewire::test(ViewOffProduct::class, ['record' => $product->getRouteKey()])
            ->assertSee('LIDL')
            ->assertSee('Milbona')
            ->assertSee('https://world.openfoodfacts.org/product/8076809513753');
    }

    public function test_view_names_the_shape_instead_of_its_contract_value(): void
    {
        $product = $this->off('8076809513753');
        (new OffCorrections)->correct($product, 'shape', 'tray', $this->admin);
        app()->setLocale('it');

        Livewire::test(ViewOffProduct::class, ['record' => $product->getRouteKey()])
            ->assertSee('Vaschetta')
            ->assertDontSee('>tray<', false);
    }

    public function test_view_of_a_not_found_product_has_no_corrections(): void
    {
        $product = $this->off('4006381333931', found: false);

        Livewire::test(ViewOffProduct::class, ['record' => $product->getRouteKey()])
            ->assertOk()
            ->assertActionHidden('correct')
            ->assertActionHidden('ratify')
            ->assertActionHidden('reload')
            ->assertActionVisible('forget');
    }

    public function test_correct_action(): void
    {
        $product = $this->off('8076809513753');

        Livewire::test(ListOffProducts::class)
            ->callAction(TestAction::make('correct')->table($product), ['field' => 'brands', 'value' => ' Milbona '])
            ->assertHasNoFormErrors();

        $this->assertSame('Milbona', $product->fresh()->overrides['brands']['value']);
        $this->assertSame($this->admin->getKey(), $product->fresh()->overrides['brands']['by']);
    }

    public function test_correct_action_can_keep_a_field_empty_and_correct_the_shape(): void
    {
        $product = $this->off('8076809513753');

        Livewire::test(ListOffProducts::class)
            ->callAction(TestAction::make('correct')->table($product), ['field' => 'quantity', 'empty' => true])
            ->callAction(TestAction::make('correct')->table($product), ['field' => 'shape', 'shape' => 'jar']);

        $overrides = $product->fresh()->overrides;
        $this->assertNull($overrides['quantity']['value']);
        $this->assertSame('jar', $overrides['shape']['value']);
    }

    public function test_correct_action_refuses_a_value_that_is_too_long(): void
    {
        $product = $this->off('8076809513753');

        Livewire::test(ListOffProducts::class)
            ->callAction(TestAction::make('correct')->table($product), ['field' => 'quantity', 'value' => str_repeat('x', 51)]);

        $this->assertNull($product->fresh()->overrides);
    }

    public function test_realign_one_field_and_all(): void
    {
        $product = $this->off('8076809513753');
        $corrections = new OffCorrections;
        $corrections->correct($product, 'brands', 'Milbona', $this->admin);
        $corrections->correct($product, 'quantity', '1 kg', $this->admin);

        Livewire::test(ListOffProducts::class)
            ->callAction(TestAction::make('realign')->table($product), ['field' => 'brands']);
        $this->assertSame(['quantity'], array_keys($product->fresh()->overrides));

        Livewire::test(ListOffProducts::class)
            ->callAction(TestAction::make('realign')->table($product), ['field' => null]);
        $this->assertNull($product->fresh()->overrides);
    }

    public function test_ratify_action(): void
    {
        $product = $this->off('8076809513753');

        Livewire::test(ListOffProducts::class)->callAction(TestAction::make('ratify')->table($product));

        $this->assertNotNull($product->fresh()->reviewed_at);
        $this->assertSame($this->admin->getKey(), $product->fresh()->reviewed_by);
    }

    public function test_forget_a_found_product_asks_for_confirmation_and_queues_completion(): void
    {
        config(['queue.default' => 'database']);
        Queue::fake();
        $product = $this->off('8076809513753');
        $household = Household::factory()->create();
        Product::factory()->create(['household_id' => $household->getKey(), 'barcode' => '8076809513753']);

        $test = Livewire::test(ListOffProducts::class)
            ->mountAction(TestAction::make('forget')->table($product));
        $this->assertTrue($test->instance()->getMountedAction()->isConfirmationRequired());
        $test->callMountedAction();

        $this->assertNull(OffProduct::find('8076809513753'));
        Queue::assertPushed(CompleteProducts::class, fn (CompleteProducts $job): bool => $job->locale === null);
    }

    public function test_correct_form_limits_the_length_of_each_field(): void
    {
        $product = $this->off('8076809513753');
        $correct = TestAction::make('correct')->table($product);

        Livewire::test(ListOffProducts::class)
            ->callAction($correct, ['field' => 'brands', 'value' => str_repeat('a', 101)])
            ->assertHasActionErrors(['value' => ['max']]);
        Livewire::test(ListOffProducts::class)
            ->callAction($correct, ['field' => 'quantity', 'value' => str_repeat('a', 51)])
            ->assertHasActionErrors(['value' => ['max']]);
        Livewire::test(ListOffProducts::class)
            ->callAction($correct, ['field' => 'brands', 'value' => str_repeat('a', 100)])
            ->assertHasNoActionErrors();
    }

    public function test_forget_a_not_found_product_needs_no_confirmation(): void
    {
        $product = $this->off('4006381333931', found: false);

        $test = Livewire::test(ListOffProducts::class)
            ->mountAction(TestAction::make('forget')->table($product));

        $this->assertFalse($test->instance()->getMountedAction()->isConfirmationRequired());
    }

    public function test_forget_in_bulk(): void
    {
        $one = $this->off('8076809513753');
        $two = $this->off('4006381333931', found: false);
        $kept = $this->off('5449000000996');

        Livewire::test(ListOffProducts::class)
            ->selectTableRecords([$one->getKey(), $two->getKey()])
            ->callAction(TestAction::make('forgetMany')->table()->bulk());

        $this->assertSame(['5449000000996'], OffProduct::pluck('barcode')->all());
    }

    public function test_reload_action_reports_the_outcome(): void
    {
        $product = $this->off('8076809513753');
        Http::fake(['world.openfoodfacts.org/*' => Http::sequence()
            ->push(['status' => 1, 'product' => ['product_name_en' => 'Greek yoghurt']])
            ->push(['status' => 0], 404)
            ->push('', 503)]);

        $test = Livewire::test(ListOffProducts::class);

        $test->callAction(TestAction::make('reload')->table($product))
            ->assertNotified(__('Updated from Open Food Facts.'));
        $this->assertSame('Greek yoghurt', $product->fresh()->data['product_name_en']);

        $test->callAction(TestAction::make('reload')->table($product))
            ->assertNotified(__('Open Food Facts no longer has this product: nothing changed.'));
        $this->assertTrue($product->fresh()->found);

        $test->callAction(TestAction::make('reload')->table($product))
            ->assertNotified(__('Open Food Facts did not answer: nothing changed.'));
        $this->assertTrue($product->fresh()->found);
    }

    public function test_correct_form_shows_how_many_households_have_the_code(): void
    {
        $product = $this->off('8076809513753');
        foreach ([1, 2] as $ignored) {
            Product::factory()->create(['household_id' => Household::factory()->create()->id, 'barcode' => '8076809513753', 'off_completed_at' => now()]);
        }
        Product::factory()->create(['household_id' => Household::factory()->create()->id, 'barcode' => '8076809513753', 'off_completed_at' => null]);

        $test = Livewire::test(ListOffProducts::class)
            ->mountAction(TestAction::make('correct')->table($product));

        $this->assertSame(
            __('This will also reach the :count households that have not changed it.', ['count' => 2]),
            (string) $test->instance()->getMountedAction()->getModalDescription(),
        );
    }
}
