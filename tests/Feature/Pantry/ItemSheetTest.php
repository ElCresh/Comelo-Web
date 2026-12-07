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
            ->assertSee('Delete Milk: use this only if you added it by mistake. This cannot be undone.');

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
}
