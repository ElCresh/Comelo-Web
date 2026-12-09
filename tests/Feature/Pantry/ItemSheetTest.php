<?php

namespace Tests\Feature\Pantry;

use App\Domain\OpenFoodFacts\CompleteProducts;
use App\Domain\Pantry\OperationNotice;
use App\Models\Household;
use App\Models\Item;
use App\Models\Operation;
use App\Models\Place;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class ItemSheetTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Household $household;

    private Place $fridge;

    private Place $freezer;

    private Product $milk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 12, 6)->setTime(10, 0));

        $this->user = User::factory()->create();
        $this->household = Household::factory()->withOwner($this->user)->create(['last_seq' => 5]);
        $this->fridge = Place::factory()->create([
            'household_id' => $this->household->id, 'name' => 'Kitchen fridge', 'type' => 'fridge', 'position' => 0,
        ]);
        $this->freezer = Place::factory()->create([
            'household_id' => $this->household->id, 'name' => 'Chest freezer', 'type' => 'freezer', 'position' => 1,
        ]);
        $this->milk = Product::factory()->create([
            'household_id' => $this->household->id, 'name' => 'Milk', 'barcode' => null, 'shape' => 'carton',
            'opened_shelf_life_days' => 4,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function item(array $attributes = []): Item
    {
        return Item::factory()->create($attributes + [
            'household_id' => $this->household->id,
            'product_id' => $this->milk->id,
            'place_id' => $this->fridge->id,
            'count' => 1,
            'expiry_date' => '2026-12-09',
            'expiry_month_only' => false,
            'opened_on' => null,
            'closed_at' => null,
        ]);
    }

    private function sheet(?string $key = null, string $mode = 'actions'): Testable
    {
        $this->actingAs($this->user);
        $sheet = Livewire::test('pantry.item-sheet', ['householdId' => $this->household->id]);

        return $key === null ? $sheet : $sheet->dispatch('open-sheet', key: $key, mode: $mode);
    }

    public function test_clicking_a_row_opens_its_sheet(): void
    {
        $item = $this->item(['count' => 2]);

        $this->actingAs($this->user)->get('/')->assertOk()
            ->assertSee("\$dispatchTo('pantry.item-sheet', 'open-sheet', { key: '{$item->id}' })")
            ->assertSee("\$dispatchTo('pantry.item-sheet', 'open-sheet', { key: '{$item->id}', mode: 'edit' })");

        $this->sheet($item->id)
            ->assertSet('open', true)
            ->assertSet('mode', 'actions')
            ->assertSet('count', 1)
            ->assertSee('Milk')
            ->assertSee('Used up')
            ->assertSee('Thrown away')
            ->assertSee('Use some')
            ->assertSee('Move')
            ->assertSee('role="dialog"', false)
            ->assertSee('autofocus', false);

        $this->sheet($item->id, 'edit')->assertSet('open', true)->assertSet('mode', 'edit');
    }

    public function test_a_tampered_array_value_is_reported_and_not_a_server_error(): void
    {
        $item = $this->item(['count' => 2]);

        $this->sheet($item->id)
            ->set('count', ['x' => 1])
            ->call('consume')
            ->assertHasErrors('count')
            ->assertSet('open', true);

        $this->sheet($item->id, 'edit')
            ->set('productTypicalShelfLifeDays', ['x'])
            ->call('saveProduct')
            ->assertSet('open', true);

        $this->assertSame(0, Operation::count());
    }

    public function test_panels_move_focus_and_escape_closes_from_anywhere(): void
    {
        $item = $this->item(['count' => 2]);

        $html = $this->sheet($item->id)->html();

        foreach (['actions', 'move', 'edit'] as $panel) {
            $this->assertStringContainsString('data-panel="'.$panel.'"', $html);
            $this->assertStringContainsString("[data-panel={$panel}]", $html);
        }
        $this->assertStringContainsString('$focus.within(', $html);
        $this->assertStringContainsString('x-on:keydown.escape.window', $html);
        $this->assertStringNotContainsString('x-on:keydown.escape.prevent.stop', $html);
    }

    public function test_consumed_takes_one_package_by_default(): void
    {
        $older = $this->item(['count' => 2, 'created_at' => now()->subDays(3)]);
        $newer = $this->item(['count' => 3, 'created_at' => now()->subDay()]);

        $this->sheet($older->id)
            ->call('consume')
            ->assertHasNoErrors()
            ->assertSet('open', false)
            ->assertDispatched('pantry-changed');

        $operation = Operation::sole();
        $this->assertSame('item.consume', $operation->type);
        $this->assertEqualsCanonicalizing(['item_id' => $older->id, 'count' => 1], (array) $operation->data);
        $this->assertSame(1, $older->fresh()->count);
        $this->assertSame(3, $newer->fresh()->count);
        $this->assertSame($this->user->id, $operation->user_id);
    }

    public function test_counter_allows_up_to_the_row_count(): void
    {
        $older = $this->item(['count' => 2, 'created_at' => now()->subDays(3)]);
        $newer = $this->item(['count' => 3, 'created_at' => now()->subDay()]);

        $this->sheet($older->id)
            ->set('count', 6)
            ->call('consume')
            ->assertHasErrors('count')
            ->assertSet('open', true);
        $this->assertSame(0, Operation::count());

        $this->sheet($older->id)
            ->set('count', 3)
            ->call('consume')
            ->assertHasNoErrors()
            ->assertSet('open', false);

        $this->assertNotNull($older->fresh()->closed_at);
        $this->assertSame(2, $newer->fresh()->count);
    }

    public function test_thrown_away_and_remove_use_their_own_types(): void
    {
        $item = $this->item(['count' => 4]);

        $this->sheet($item->id)->call('discard')->assertHasNoErrors();
        $this->sheet($item->id)->set('count', 2)->call('remove')->assertHasNoErrors();

        $this->assertEqualsCanonicalizing(['item.discard', 'item.remove'], Operation::pluck('type')->all());
        $this->assertSame(1, $item->fresh()->count);
    }

    public function test_throwing_away_asks_first_and_changes_nothing(): void
    {
        $item = $this->item(['count' => 4]);

        $this->sheet($item->id)->set('count', 3)->call('askDiscard')
            ->assertSet('confirmDiscard', true)
            ->assertSee('Mark 3 packages of Milk as thrown away.')
            ->assertSee('Throw this product away?');

        $this->assertSame(0, Operation::count());
        $this->assertSame(4, $item->fresh()->count);
    }

    public function test_confirming_throws_away_exactly_the_chosen_count(): void
    {
        $item = $this->item(['count' => 4]);

        $this->sheet($item->id)->set('count', 3)->call('askDiscard')->call('discard')
            ->assertHasNoErrors()->assertSet('confirmDiscard', false);

        $this->assertSame(['item.discard'], Operation::pluck('type')->all());
        $this->assertSame(1, $item->fresh()->count);
    }

    public function test_cancelling_the_discard_confirmation_changes_nothing(): void
    {
        $item = $this->item(['count' => 4]);

        $this->sheet($item->id)->call('askDiscard')->set('confirmDiscard', false);

        $this->assertSame(0, Operation::count());
        $this->assertSame(4, $item->fresh()->count);
    }

    public function test_discard_confirmation_refuses_a_count_past_the_line(): void
    {
        $item = $this->item(['count' => 2]);

        $this->sheet($item->id)->set('count', 5)->call('askDiscard')
            ->assertSet('confirmDiscard', false)->assertHasErrors('count');
    }

    public function test_deleting_asks_first_and_confirming_deletes_the_chosen_count(): void
    {
        $item = $this->item(['count' => 4]);

        $sheet = $this->sheet($item->id)->set('count', 2)->call('askRemove')
            ->assertSet('confirmRemove', true)
            ->assertSee('Delete this product?')
            ->assertSee('Delete Milk only if you added it by mistake. This cannot be undone.');

        $this->assertSame(0, Operation::count());
        $this->assertSame(4, $item->fresh()->count);

        $sheet->call('remove')->assertHasNoErrors()->assertSet('confirmRemove', false);

        $this->assertSame(['item.remove'], Operation::pluck('type')->all());
        $this->assertSame(2, $item->fresh()->count);
    }

    public function test_cancelling_the_delete_confirmation_changes_nothing(): void
    {
        $item = $this->item(['count' => 4]);

        $this->sheet($item->id)->call('askRemove')->set('confirmRemove', false);

        $this->assertSame(0, Operation::count());
        $this->assertSame(4, $item->fresh()->count);
    }

    public function test_consuming_still_runs_immediately(): void
    {
        $item = $this->item(['count' => 4]);

        $this->sheet($item->id)->set('count', 2)->call('consume')->assertHasNoErrors();

        $this->assertSame(['item.consume'], Operation::pluck('type')->all());
        $this->assertSame(2, $item->fresh()->count);
    }

    public function test_use_some_opens_one_package_with_last_shelf_life(): void
    {
        $item = $this->item(['count' => 3]);

        $this->sheet($item->id)
            ->assertSet('openedShelfLifeDays', 4)
            ->call('useSome')
            ->assertHasNoErrors()
            ->assertSet('open', false);

        $operation = Operation::sole();
        $this->assertSame('item.open', $operation->type);
        $this->assertSame($item->id, $operation->data->item_id);
        $this->assertSame('2026-12-06', $operation->data->opened_on);
        $this->assertSame(4, $operation->data->opened_shelf_life_days);

        $opened = Item::findOrFail($operation->data->new_item_id);
        $this->assertSame('2026-12-06', $opened->opened_on);
        $this->assertSame(4, $opened->opened_shelf_life_days);
        $this->assertSame(2, $item->fresh()->count);

        // The proposal can be changed, and becomes the product's last value.
        $this->sheet($item->id)->set('openedShelfLifeDays', '2')->call('useSome')->assertHasNoErrors();
        $this->assertSame(2, $this->milk->fresh()->opened_shelf_life_days);
    }

    public function test_use_some_is_hidden_on_an_opened_item(): void
    {
        $opened = $this->item(['opened_on' => '2026-12-05', 'opened_shelf_life_days' => 3]);

        $this->sheet($opened->id)
            ->assertSee('Used up')
            ->assertDontSee('Use some')
            ->call('useSome');

        $this->assertSame(0, Operation::count());
    }

    public function test_move_sends_item_move_to_another_place(): void
    {
        $item = $this->item(['count' => 3]);

        $this->sheet($item->id)
            ->assertSee('Chest freezer')
            ->set('count', 2)
            ->call('moveTo', $this->freezer->id)
            ->assertHasNoErrors()
            ->assertSet('open', false);

        $operation = Operation::sole();
        $this->assertSame('item.move', $operation->type);
        $this->assertSame($this->freezer->id, $operation->data->place_id);
        $this->assertSame(2, $operation->data->count);
        $target = Item::findOrFail($operation->data->target_item_id);
        $this->assertSame($this->freezer->id, $target->place_id);
        $this->assertSame(2, $target->count);
        $this->assertSame(1, $item->fresh()->count);

        // A second move joins the identical item already in the freezer.
        $this->sheet($item->id)->call('moveTo', $this->freezer->id)->assertHasNoErrors();
        $this->assertSame($target->id, Operation::whereKeyNot($operation->id)->sole()->data->target_item_id);
        $this->assertSame(3, $target->fresh()->count);
    }

    public function test_edit_item_updates_expiry_only(): void
    {
        $older = $this->item(['count' => 2, 'created_at' => now()->subDays(3)]);
        $newer = $this->item(['count' => 1, 'created_at' => now()->subDay()]);

        $this->sheet($older->id, 'edit')
            ->assertSet('expiryDate', '2026-12-09')
            ->set('expiryDate', '2027-03-01')
            ->set('expiryMonthOnly', true)
            ->call('saveItem')
            ->assertHasNoErrors()
            ->assertSet('open', false)
            ->assertDispatched('pantry-changed');

        $operations = Operation::all();
        $this->assertSame(['item.update', 'item.update'], $operations->pluck('type')->all());
        $this->assertEqualsCanonicalizing([$older->id, $newer->id], $operations->map(fn ($op) => $op->data->item_id)->all());

        foreach ($operations as $operation) {
            $this->assertEqualsCanonicalizing(['item_id', 'expiry_date', 'expiry_month_only'], array_keys((array) $operation->data));
        }

        foreach ([$older, $newer] as $item) {
            $item = $item->fresh();
            $this->assertSame('2027-03-01', $item->expiry_date);
            $this->assertTrue($item->expiry_month_only);
            $this->assertSame($this->fridge->id, $item->place_id);
            $this->assertSame($this->milk->id, $item->product_id);
        }
        $this->assertSame(2, $older->fresh()->count);
    }

    public function test_edit_product_updates_name_shape_and_barcode(): void
    {
        Queue::fake();
        config(['queue.default' => 'database']);
        $item = $this->item();

        $this->sheet($item->id, 'edit')
            ->assertSet('productName', 'Milk')
            ->set('productName', 'Whole milk')
            ->set('productShape', 'bottle')
            ->set('productBarcode', '8076809513753')
            ->call('saveProduct')
            ->assertHasNoErrors()
            ->assertSet('open', false)
            ->assertDispatched('pantry-changed');

        $operation = Operation::sole();
        $this->assertSame('product.update', $operation->type);
        $this->assertEqualsCanonicalizing(['product_id', 'name', 'shape', 'barcode'], array_keys((array) $operation->data));

        $milk = $this->milk->fresh();
        $this->assertSame('Whole milk', $milk->name);
        $this->assertSame('bottle', $milk->shape);
        $this->assertSame('8076809513753', $milk->barcode);
        Queue::assertPushed(CompleteProducts::class, fn (CompleteProducts $job) => $job->householdId === $this->household->id);
    }

    public function test_consuming_a_row_emptied_elsewhere_shows_a_notice_and_refreshes(): void
    {
        $item = $this->item(['count' => 2]);
        $sheet = $this->sheet($item->id);

        $item->forceFill(['count' => 0, 'closed_at' => now()])->save();

        $sheet->call('consume')
            ->assertSet('open', false)
            ->assertDispatched('pantry-changed')
            ->assertSee('This product is no longer in the pantry.');
        $this->assertSame(0, Operation::count());

        // Fewer packages left than asked: applied in part, with a warning.
        $other = $this->item(['count' => 3]);
        $sheet = $this->sheet($other->id)->set('count', 3);
        $other->forceFill(['count' => 1])->save();

        $sheet->call('consume')
            ->assertSet('open', false)
            ->assertDispatched('pantry-changed')
            ->assertSee('Fewer packages were left than that');
        $this->assertSame('reduced', Operation::sole()->status);
    }

    public function test_contract_errors_show_on_the_form_fields(): void
    {
        app()->setLocale('it');
        $item = $this->item(['count' => 2]);

        $this->sheet($item->id)
            ->set('count', 0)
            ->call('consume')
            ->assertHasErrors(['count' => 'Il campo quantità deve essere almeno 1.'])
            ->assertSet('open', true);

        $this->sheet($item->id, 'edit')
            ->set('productTypicalShelfLifeDays', '0')
            ->call('saveProduct')
            ->assertHasErrors(['productTypicalShelfLifeDays' => 'Il campo durata tipica in giorni deve essere almeno 1.']);

        $this->sheet($item->id)
            ->set('openedShelfLifeDays', '0')
            ->call('useSome')
            ->assertHasErrors(['openedShelfLifeDays' => 'Il campo giorni dopo l\'apertura deve essere almeno 1.']);

        $this->assertSame(0, Operation::count());
    }

    public function test_a_rejected_barcode_shows_on_its_field_and_keeps_the_sheet_open(): void
    {
        $item = $this->item();

        $this->sheet($item->id, 'edit')
            ->set('productBarcode', '12345')
            ->call('saveProduct')
            ->assertHasErrors(['productBarcode' => 'This barcode is not valid.'])
            ->assertSet('open', true)
            ->assertNotDispatched('pantry-changed');

        $this->assertSame('rejected', Operation::sole()->status);
        $this->assertNull($this->milk->fresh()->barcode);
    }

    public function test_page_reloads_when_the_sheet_changed_the_pantry(): void
    {
        $this->actingAs($this->user);
        $page = Livewire::test('pages::pantry')->assertDontSee('Butter');

        $butter = Product::factory()->create(['household_id' => $this->household->id, 'name' => 'Butter']);
        $this->item(['product_id' => $butter->id]);

        $page->dispatch('pantry-changed')->assertSee('Butter');
    }

    public function test_other_households_cannot_be_opened(): void
    {
        $stranger = User::factory()->create();
        $this->item();

        $this->actingAs($stranger);
        Livewire::test('pantry.item-sheet', ['householdId' => $this->household->id])
            ->dispatch('open-sheet', key: Item::first()->id)
            ->assertSet('open', false)
            ->assertDontSee('Milk');
    }

    private function multipack(array $product = []): Product
    {
        return Product::factory()->create($product + [
            'household_id' => $this->household->id, 'name' => 'Yogurt', 'barcode' => null, 'shape' => 'jar',
            'package_description' => '4 x 125 g', 'units_per_package' => 4,
        ]);
    }

    public function test_split_is_offered_only_for_a_multipack_product_and_a_packages_item(): void
    {
        $yogurt = $this->multipack();
        $packages = $this->item(['product_id' => $yogurt->id, 'count' => 2]);
        $pieces = $this->item(['product_id' => $yogurt->id, 'count' => 8, 'counts_pieces' => true, 'expiry_date' => '2026-12-20']);
        $milk = $this->item(['count' => 2, 'expiry_date' => '2026-12-21']);
        $single = $this->item(['product_id' => $this->multipack(['name' => 'Rice', 'units_per_package' => 1])->id]);
        $undecided = $this->item(['product_id' => $this->multipack(['name' => 'Oats', 'units_per_package' => null])->id]);

        $this->sheet($packages->id)->assertSee('Counts packs (of 4 jars)')->assertSee('Split into jars');
        $this->sheet($pieces->id)->assertDontSee('Split into')->assertDontSee('Counts packs');
        $this->sheet($milk->id)->assertDontSee('Split into');
        $this->sheet($single->id)->assertDontSee('Split into');
        $this->sheet($undecided->id)->assertDontSee('Split into');

        // Italian: the piece name follows the shape.
        app()->setLocale('it');
        $this->sheet($packages->id)->assertSee('Conta le confezioni (da 4 vasetti)')->assertSee('Dividi in vasetti');
    }

    public function test_the_split_is_a_link_in_a_line_under_the_details_not_an_action_button(): void
    {
        $item = $this->item(['product_id' => $this->multipack(['units_per_package' => 2])->id, 'count' => 2]);

        $html = $this->sheet($item->id)->assertSeeHtml('data-test="split"')->html();

        $this->assertMatchesRegularExpression('/comelo-item-sheet__details.*comelo-item-sheet__line.*Counts packs \(of 2 jars\).*data-test="split".*Split into jars/s', $html);
        $this->assertDoesNotMatchRegularExpression('/comelo-item-sheet__actions.*data-test="split".*Delete \(added by mistake\)/s', $html);

        $this->sheet($item->id)->call('askSplit')->assertSet('confirmSplit', true);
    }

    public function test_the_counter_of_a_packs_row_is_called_packs_and_a_pieces_row_names_its_pieces(): void
    {
        $yogurt = $this->multipack();
        $packs = $this->item(['product_id' => $yogurt->id, 'count' => 3]);
        $pieces = $this->item(['product_id' => $yogurt->id, 'count' => 5, 'counts_pieces' => true, 'expiry_date' => '2026-12-30']);

        $this->sheet($packs->id)->assertSee('>Packs</label>', false)->assertDontSee('How many');
        $this->sheet($pieces->id)->assertSee('>Jars</label>', false);

        app()->setLocale('it');
        $this->sheet($packs->id)->assertSee('>Confezioni</label>', false);
    }

    public function test_split_asks_first_and_changes_nothing(): void
    {
        $item = $this->item(['product_id' => $this->multipack()->id, 'count' => 2]);

        $this->sheet($item->id)->call('askSplit')
            ->assertSet('confirmSplit', true)
            ->assertSee('Split into jars?')
            ->assertSee('Each package of Yogurt becomes 4 jars.');

        $this->assertSame(0, Operation::count());
        $this->assertSame(2, $item->fresh()->count);
    }

    public function test_split_sends_one_item_split_per_item_of_the_row_with_the_products_n(): void
    {
        $yogurt = $this->multipack();
        $older = $this->item(['product_id' => $yogurt->id, 'count' => 2, 'created_at' => now()->subDays(3)]);
        $newer = $this->item(['product_id' => $yogurt->id, 'count' => 1, 'created_at' => now()->subDay()]);

        $this->sheet($older->id)->call('askSplit')->call('split')
            ->assertHasNoErrors()
            ->assertSet('confirmSplit', false)
            ->assertSet('open', false)
            ->assertDispatched('pantry-changed');

        $operations = Operation::orderBy('received_at')->orderBy('id')->get();
        $this->assertSame(['item.split', 'item.split'], $operations->pluck('type')->all());
        $this->assertSame([$older->id, $newer->id], $operations->map(fn ($operation) => $operation->data->item_id)->all());
        $this->assertSame([4, 4], $operations->map(fn ($operation) => $operation->data->units_per_package)->all());
        $newIds = $operations->map(fn ($operation) => $operation->data->new_item_id)->all();
        $this->assertCount(2, array_unique($newIds));

        $this->assertSame(8, $older->fresh()->count);
        $this->assertTrue($older->fresh()->counts_pieces);
        $this->assertSame(4, $newer->fresh()->count);
        $this->assertTrue($newer->fresh()->counts_pieces);

        // Now the line counts pieces, and the action is gone.
        $this->sheet($older->id)->assertDontSee('Split into');
    }

    public function test_splitting_an_opened_item_leaves_an_opened_piece_and_the_rest_closed(): void
    {
        $item = $this->item(['product_id' => $this->multipack()->id, 'count' => 1, 'opened_on' => '2026-12-05', 'opened_shelf_life_days' => 4]);

        $this->sheet($item->id)->call('askSplit')->assertSee('The open package of Yogurt becomes 4 jars: 1 in use and 3 still closed.')->call('split')->assertHasNoErrors();

        $this->assertSame(1, $item->fresh()->count);
        $this->assertTrue($item->fresh()->counts_pieces);
        $rest = Item::where('product_id', $item->product_id)->where('id', '!=', $item->id)->sole();
        $this->assertSame(3, $rest->count);
        $this->assertNull($rest->opened_on);
    }

    public function test_split_uses_the_n_the_person_saw(): void
    {
        $yogurt = $this->multipack();
        $item = $this->item(['product_id' => $yogurt->id, 'count' => 2]);

        $sheet = $this->sheet($item->id)->call('askSplit');
        $yogurt->forceFill(['units_per_package' => 6])->save();
        $sheet->call('split');

        $this->assertSame(8, $item->fresh()->count);
    }

    public function test_split_is_refused_when_the_product_is_not_a_multipack(): void
    {
        $item = $this->item(['count' => 2]);

        $this->sheet($item->id)->call('askSplit')->assertSet('confirmSplit', false)->call('split');

        $this->assertSame(0, Operation::count());
    }

    public function test_an_item_that_counts_pieces_says_jars_not_packages(): void
    {
        $item = $this->item(['product_id' => $this->multipack()->id, 'count' => 5, 'counts_pieces' => true]);

        $this->sheet($item->id)
            ->assertSee('5 jars of 125 g')
            ->assertSee('>Jars</label>', false)
            ->set('count', 7)
            ->call('consume')
            ->assertHasErrors('count');

        $this->assertSame(
            'There are only 5 jars.',
            $this->sheet($item->id)->set('count', 7)->call('consume')->errors()->first('count'),
        );
        $this->assertSame('There is only 1 jar.', $this->sheet($this->item(['product_id' => $this->multipack()->id, 'count' => 1, 'counts_pieces' => true, 'expiry_date' => '2026-12-30'])->id)
            ->set('count', 3)->call('consume')->errors()->first('count'));

        $this->sheet($item->id)->set('count', 2)->call('askDiscard')
            ->assertSee('Throw away 2 jars of Yogurt.')
            ->assertDontSee('Mark 2 packages of Yogurt as thrown away.');

        // Packages stay as they are.
        $milk = $this->item(['count' => 4, 'expiry_date' => '2026-12-22']);
        $this->sheet($milk->id)->set('count', 3)->call('askDiscard')->assertSee('Mark 3 packages of Milk as thrown away.');
    }

    public function test_the_insufficient_count_notice_names_the_pieces(): void
    {
        $item = $this->item(['product_id' => $this->multipack(['shape' => 'bottle'])->id, 'count' => 3, 'counts_pieces' => true]);
        $sheet = $this->sheet($item->id)->set('count', 3);
        $item->forceFill(['count' => 1])->save();

        $sheet->call('consume')->assertSee('Fewer bottles were left than that');
        $this->assertSame('reduced', Operation::sole()->status);
    }

    public function test_the_product_form_edits_the_pieces_per_package_from_1_to_99(): void
    {
        Queue::fake();
        $yogurt = $this->multipack();
        $item = $this->item(['product_id' => $yogurt->id, 'count' => 2]);

        $this->sheet($item->id, 'edit')
            ->assertSet('productUnitsPerPackage', 4)
            ->assertSee('Jars per pack')
            ->assertDontSee('Pieces per package')
            ->set('productUnitsPerPackage', 6)
            ->call('saveProduct')
            ->assertHasNoErrors()
            ->assertSet('open', false);

        $operation = Operation::sole();
        $this->assertSame('product.update', $operation->type);
        $this->assertEqualsCanonicalizing(['product_id', 'units_per_package'], array_keys((array) $operation->data));
        $this->assertSame(6, $yogurt->fresh()->units_per_package);
        // Changing it never touches the items.
        $this->assertSame(2, $item->fresh()->count);
        $this->assertFalse($item->fresh()->counts_pieces);

        $this->sheet($item->id, 'edit')->set('productUnitsPerPackage', 1)->call('saveProduct')->assertHasNoErrors();
        $this->assertSame(1, $yogurt->fresh()->units_per_package);

        foreach ([0, 100] as $value) {
            $this->sheet($item->id, 'edit')->set('productUnitsPerPackage', $value)->call('saveProduct')
                ->assertHasErrors('productUnitsPerPackage')->assertSet('open', true);
        }
        $this->assertSame(1, $yogurt->fresh()->units_per_package);
    }

    public function test_a_product_without_a_decision_can_be_given_pieces_per_package(): void
    {
        $item = $this->item(['count' => 1]);

        // The counter starts at 1, but a product left untouched keeps no decision.
        $this->sheet($item->id, 'edit')
            ->assertSet('productUnitsPerPackage', 1)
            ->call('saveProduct')
            ->assertSet('open', false);
        $this->assertSame(0, Operation::count());
        $this->assertNull($this->milk->fresh()->units_per_package);

        $this->sheet($item->id, 'edit')->set('productUnitsPerPackage', 3)->call('saveProduct')->assertHasNoErrors();
        $this->assertSame(3, $this->milk->fresh()->units_per_package);
    }

    public function test_choosing_1_on_a_product_without_a_decision_is_a_decision(): void
    {
        $item = $this->item(['count' => 1]);

        $this->sheet($item->id, 'edit')->set('productUnitsPerPackage', 2)->set('productUnitsPerPackage', 1)->call('saveProduct')->assertHasNoErrors();

        $this->assertSame(1, $this->milk->fresh()->units_per_package);
    }

    public function test_the_product_counter_is_named_after_the_shape_in_both_languages(): void
    {
        $item = $this->item(['product_id' => $this->multipack()->id, 'count' => 2]);
        $bag = $this->item(['product_id' => $this->multipack(['name' => 'Coffee', 'shape' => 'bag', 'units_per_package' => 2])->id, 'count' => 1, 'expiry_date' => '2026-12-31']);

        $this->sheet($item->id, 'edit')->assertSee('Jars per pack')->assertSee('One less: Jars per pack');
        $this->sheet($bag->id, 'edit')->assertSee('Pieces per pack');

        app()->setLocale('it');
        $this->sheet($item->id, 'edit')->assertSee('Vasetti per confezione');
    }

    public function test_the_product_counter_follows_a_shape_picked_before_saving(): void
    {
        $item = $this->item(['product_id' => $this->multipack()->id, 'count' => 2]);

        $this->sheet($item->id, 'edit')
            ->assertSee('Jars per pack')
            ->set('productShape', 'bottle')
            ->assertSee('Bottles per pack')
            ->assertDontSee('Jars per pack')
            ->set('productShape', '')
            ->assertSee('Jars per pack');

        app()->setLocale('it');
        $this->sheet($item->id, 'edit')->set('productShape', 'bottle')->assertSee('Bottiglie per confezione');
    }

    public function test_notices_of_pieces_and_of_a_rejected_split_read_well(): void
    {
        $this->assertSame('The change was not saved. Try again.', OperationNotice::message('id_conflict', null, 'item.split'));
        $this->assertSame('That place already exists.', OperationNotice::message('id_conflict'));
        $this->assertSame('This was already split.', OperationNotice::message('already_split'));
        $this->assertSame('This product is already open.', OperationNotice::message('already_opened', 'jars'));
        $this->assertSame('This package is already open.', OperationNotice::message('already_opened'));

        app()->setLocale('it');
        $this->assertSame('La modifica non è stata salvata. Riprova.', OperationNotice::message('id_conflict', null, 'item.split'));
        $this->assertSame('Restavano meno vasetti: il resto era già stato tolto.', OperationNotice::message('insufficient_count', 'vasetti'));
        $this->assertSame('Questo prodotto non è aperto.', OperationNotice::message('not_opened', 'vasetti'));
        $this->assertSame('È già stato diviso.', OperationNotice::message('already_split'));
    }

    public function test_the_opened_split_confirmation_says_one_piece_stays_open_in_italian(): void
    {
        $item = $this->item(['product_id' => $this->multipack()->id, 'count' => 1, 'opened_on' => '2026-12-05']);
        app()->setLocale('it');

        $this->sheet($item->id)->call('askSplit')
            ->assertSee('La confezione aperta di Yogurt diventa 4 vasetti: 1 in uso e 3 da aprire.');
    }

    public function test_a_pieces_row_moves_into_its_own_target_not_a_packages_row(): void
    {
        $yogurt = $this->multipack();
        $pieces = $this->item(['product_id' => $yogurt->id, 'count' => 8, 'counts_pieces' => true, 'expiry_date' => '2026-12-20']);
        $packages = $this->item(['product_id' => $yogurt->id, 'count' => 2, 'place_id' => $this->freezer->id, 'expiry_date' => '2026-12-20']);

        $this->sheet($pieces->id)->set('count', 3)->call('moveTo', $this->freezer->id)->assertHasNoErrors();

        $operation = Operation::sole();
        $this->assertSame('applied', $operation->status);
        $this->assertNotSame($packages->id, $operation->data->target_item_id);
        $this->assertSame(5, $pieces->fresh()->count);
        $this->assertSame(2, $packages->fresh()->count);
        $target = Item::findOrFail($operation->data->target_item_id);
        $this->assertSame(3, $target->count);
        $this->assertTrue($target->counts_pieces);
        $this->assertSame($this->freezer->id, $target->place_id);
    }

    public function test_a_packages_row_moves_into_its_own_target_not_a_pieces_row(): void
    {
        $yogurt = $this->multipack();
        $packages = $this->item(['product_id' => $yogurt->id, 'count' => 4, 'expiry_date' => '2026-12-20']);
        $pieces = $this->item(['product_id' => $yogurt->id, 'count' => 8, 'counts_pieces' => true, 'place_id' => $this->freezer->id, 'expiry_date' => '2026-12-20']);

        $this->sheet($packages->id)->set('count', 2)->call('moveTo', $this->freezer->id)->assertHasNoErrors();

        $operation = Operation::sole();
        $this->assertSame('applied', $operation->status);
        $this->assertNotSame($pieces->id, $operation->data->target_item_id);
        $this->assertSame(2, $packages->fresh()->count);
        $this->assertSame(8, $pieces->fresh()->count);
        $target = Item::findOrFail($operation->data->target_item_id);
        $this->assertSame(2, $target->count);
        $this->assertFalse($target->counts_pieces);
    }

    public function test_a_row_still_joins_an_identical_row_when_moved(): void
    {
        $yogurt = $this->multipack();
        $source = $this->item(['product_id' => $yogurt->id, 'count' => 8, 'counts_pieces' => true, 'expiry_date' => '2026-12-20']);
        $target = $this->item(['product_id' => $yogurt->id, 'count' => 2, 'counts_pieces' => true, 'place_id' => $this->freezer->id, 'expiry_date' => '2026-12-20']);

        $this->sheet($source->id)->set('count', 3)->call('moveTo', $this->freezer->id)->assertHasNoErrors();

        $this->assertSame($target->id, Operation::sole()->data->target_item_id);
        $this->assertSame(5, $target->fresh()->count);
    }

    /**
     * A line of jars of a product with $units jars per pack.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function jars(int $count, ?int $units = 8, array $attributes = []): Item
    {
        return $this->item($attributes + [
            'product_id' => $this->multipack(['units_per_package' => $units])->id,
            'count' => $count,
            'counts_pieces' => true,
        ]);
    }

    public function test_the_correction_line_shows_the_quantity_and_adds_one_pack_of_pieces(): void
    {
        $item = $this->jars(8);

        $html = $this->sheet($item->id)
            ->assertSee('In pantry: 8 jars')
            ->call('addPack')
            ->assertHasNoErrors()
            ->assertSet('open', true)
            ->assertSee('In pantry: 16 jars')
            ->assertDispatched('pantry-changed')
            ->html();

        $operation = Operation::sole();
        $this->assertSame('item.add', $operation->type);
        $this->assertSame($item->id, $operation->data->item_id);
        $this->assertSame($item->product_id, $operation->data->product_id);
        $this->assertSame($this->fridge->id, $operation->data->place_id);
        $this->assertSame(8, $operation->data->count);
        $this->assertSame(16, $item->fresh()->count);
        $this->assertSame(1, Item::count());

        // The sheet's counter now goes up to the new count.
        $this->assertStringContainsString('max="16"', $html);
    }

    public function test_removing_one_pack_is_disabled_at_one_pack_or_less(): void
    {
        $item = $this->jars(8);

        $this->assertMatchesRegularExpression('/<button[^>]*data-test="remove-pack"[^>]*\sdisabled/s', $this->sheet($item->id)->html());
        $this->sheet($item->id)->call('removePack')->assertSet('open', true);

        $this->assertSame(0, Operation::count());
        $this->assertSame(8, $item->fresh()->count);

        $item->forceFill(['count' => 16])->save();

        $sheet = $this->sheet($item->id);
        $this->assertDoesNotMatchRegularExpression('/<button[^>]*data-test="remove-pack"[^>]*\sdisabled/s', $sheet->html());

        $sheet->call('removePack')->assertHasNoErrors()->assertSet('open', true)->assertSee('In pantry: 8 jars');

        $this->assertSame(['item.remove'], Operation::pluck('type')->all());
        $this->assertEqualsCanonicalizing(['item_id' => $item->id, 'count' => 8], (array) Operation::sole()->data);
        $this->assertSame(8, $item->fresh()->count);
        $this->assertMatchesRegularExpression('/<button[^>]*data-test="remove-pack"[^>]*\sdisabled/s', $sheet->html());
    }

    public function test_two_quick_removals_never_take_the_last_pack(): void
    {
        $item = $this->jars(16);

        $this->sheet($item->id)->call('removePack')->call('removePack')->assertSet('open', true);

        $this->assertSame(1, Operation::count());
        $this->assertSame(8, $item->fresh()->count);
        $this->assertNull($item->fresh()->closed_at);
    }

    public function test_a_pack_item_steps_by_one(): void
    {
        $item = $this->item(['product_id' => $this->multipack()->id, 'count' => 2]);

        $sheet = $this->sheet($item->id)->assertSee('In pantry: 2 packs')
            ->call('addPack')->assertSee('In pantry: 3 packs');
        $this->assertSame(3, $item->fresh()->count);

        $sheet->call('removePack')->call('removePack')->assertSee('In pantry: 1 pack');
        $this->assertSame(1, $item->fresh()->count);

        // One pack is the least: "−" does nothing more.
        $sheet->call('removePack');
        $this->assertSame(1, $item->fresh()->count);
        $this->assertEqualsCanonicalizing(['item.add', 'item.remove', 'item.remove'], Operation::pluck('type')->all());
        $this->assertSame([1, 1, 1], Operation::all()->map(fn (Operation $operation): int => $operation->data->count)->all());
    }

    public function test_pieces_without_a_pack_size_step_by_one(): void
    {
        $undecided = $this->jars(3, null);
        $single = $this->jars(3, 1, ['expiry_date' => '2026-12-30']);

        $this->sheet($undecided->id)->call('addPack');
        $this->assertSame(4, $undecided->fresh()->count);
        $this->sheet($undecided->id)->call('removePack');
        $this->assertSame(3, $undecided->fresh()->count);

        $this->sheet($single->id)->call('removePack');
        $this->assertSame(2, $single->fresh()->count);
    }

    public function test_pieces_not_a_multiple_of_the_pack(): void
    {
        $item = $this->jars(5);

        $sheet = $this->sheet($item->id);
        $this->assertMatchesRegularExpression('/<button[^>]*data-test="remove-pack"[^>]*\sdisabled/s', $sheet->html());

        $sheet->call('removePack');
        $this->assertSame(5, $item->fresh()->count);

        $sheet->call('addPack')->assertSee('In pantry: 13 jars');
        $this->assertSame(13, $item->fresh()->count);
        $this->assertSame(['item.add'], Operation::pluck('type')->all());
    }

    public function test_a_row_of_two_identical_items_loses_one_pack_in_total(): void
    {
        $older = $this->jars(8, 8, ['created_at' => now()->subDays(2)]);
        $newer = $this->item(['product_id' => $older->product_id, 'count' => 8, 'counts_pieces' => true, 'created_at' => now()->subDay()]);

        $this->sheet($older->id)->assertSee('In pantry: 16 jars')
            ->call('removePack')->assertSet('open', true)->assertSee('In pantry: 8 jars');

        $this->assertSame(8, (int) Item::whereNull('closed_at')->sum('count'));
        $this->assertSame($older->id, Operation::sole()->data->item_id);
    }

    public function test_an_opened_item_has_no_correction_line(): void
    {
        $item = $this->item(['count' => 1, 'opened_on' => '2026-12-05']);

        $this->sheet($item->id)
            ->assertDontSee('In pantry:')
            ->assertDontSeeHtml('data-test="add-pack"')
            ->assertDontSeeHtml('data-test="remove-pack"')
            ->call('addPack')
            ->call('removePack');

        $this->assertSame(0, Operation::count());
        $this->assertSame(1, $item->fresh()->count);
    }

    public function test_the_correction_buttons_say_what_they_do(): void
    {
        $item = $this->jars(16);

        $html = $this->sheet($item->id)->html();

        $this->assertMatchesRegularExpression('/<button[^>]*aria-label="Remove one pack"[^>]*data-test="remove-pack"[^>]*wire:loading.attr="disabled"/s', $html);
        $this->assertMatchesRegularExpression('/<button[^>]*aria-label="Add one pack"[^>]*data-test="add-pack"[^>]*wire:loading.attr="disabled"/s', $html);
        $this->assertMatchesRegularExpression('/data-test="correction"[^>]*x-show="\$wire.mode === \'actions\'"/', $html);
        $this->assertMatchesRegularExpression('/aria-live="polite"[^>]*>In pantry: 16 jars</', $html);
    }

    public function test_the_correction_line_reads_in_italian(): void
    {
        $jars = $this->jars(16);
        $packs = $this->item(['product_id' => $this->multipack()->id, 'count' => 2, 'expiry_date' => '2026-12-30']);
        app()->setLocale('it');

        $this->sheet($jars->id)
            ->assertSee('In dispensa: 16 vasetti')
            ->assertSeeHtml('aria-label="Aggiungi una confezione"')
            ->assertSeeHtml('aria-label="Togli una confezione"');
        $this->sheet($packs->id)->assertSee('In dispensa: 2 confezioni');
    }
}
