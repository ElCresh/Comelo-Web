<?php

namespace Tests\Feature\Pantry;

use App\Models\Household;
use App\Models\Item;
use App\Models\Operation;
use App\Models\Place;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class PlacesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Household $household;

    private Place $fridge;

    private Place $freezer;

    private Place $pantry;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->household = Household::factory()->withOwner($this->user)->create(['last_seq' => 5]);
        $this->fridge = $this->place('Fridge', 'fridge', 0);
        $this->freezer = $this->place('Freezer', 'freezer', 1);
        $this->pantry = $this->place('Cupboard', 'pantry', 2);
    }

    private function place(string $name, string $type, int $position, ?Household $household = null): Place
    {
        return Place::factory()->create([
            'household_id' => ($household ?? $this->household)->id, 'name' => $name, 'type' => $type, 'position' => $position,
        ]);
    }

    private function sheet(): Testable
    {
        $this->actingAs($this->user);

        return Livewire::test('pantry.places', ['householdId' => $this->household->id])->call('openForm');
    }

    /**
     * @return list<string>
     */
    private function operationTypes(): array
    {
        return Operation::where('household_id', $this->household->id)->orderBy('received_at')->orderBy('id')->pluck('type')->all();
    }

    public function test_the_page_has_a_places_button(): void
    {
        $this->actingAs($this->user)->get('/')->assertOk()
            ->assertSee("\$dispatchTo('pantry.places', 'open-places')", false);
    }

    public function test_the_sheet_lists_the_places_in_order(): void
    {
        $this->sheet()->assertSet('open', true)->assertSeeInOrder(['Fridge', 'Freezer', 'Cupboard']);
    }

    public function test_create_place_with_type(): void
    {
        $this->sheet()
            ->call('startCreate')
            ->set('name', 'Cellar')
            ->set('type', 'other')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('pantry-changed')
            ->assertSet('open', true);

        $this->assertSame(['place.create'], $this->operationTypes());
        $place = Place::where('household_id', $this->household->id)->where('name', 'Cellar')->sole();
        $this->assertSame('other', $place->type);
        $this->assertSame(3, $place->position);
    }

    public function test_a_new_place_needs_a_name_and_a_valid_type(): void
    {
        $this->sheet()
            ->call('startCreate')
            ->set('name', '  ')
            ->set('type', 'garage')
            ->call('save')
            ->assertHasErrors(['name', 'type']);

        $this->assertSame([], $this->operationTypes());
    }

    public function test_rename_and_change_type(): void
    {
        $this->sheet()
            ->call('startEdit', $this->fridge->id)
            ->assertSet('name', 'Fridge')
            ->assertSet('type', 'fridge')
            ->set('name', 'Kitchen fridge')
            ->set('type', 'freezer')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('pantry-changed');

        $this->assertSame(['place.update'], $this->operationTypes());
        $this->fridge->refresh();
        $this->assertSame('Kitchen fridge', $this->fridge->name);
        $this->assertSame('freezer', $this->fridge->type);
        $this->assertSame(0, $this->fridge->position);
    }

    public function test_saving_without_changes_sends_nothing(): void
    {
        $this->sheet()->call('startEdit', $this->fridge->id)->call('save')->assertHasNoErrors();

        $this->assertSame([], $this->operationTypes());
    }

    public function test_reorder_sends_place_update_positions(): void
    {
        $this->sheet()->call('moveUp', $this->freezer->id)->assertDispatched('pantry-changed');

        $this->assertSame(['place.update', 'place.update'], $this->operationTypes());
        $this->assertSame(1, $this->fridge->refresh()->position);
        $this->assertSame(0, $this->freezer->refresh()->position);
        $this->assertSame(2, $this->pantry->refresh()->position);

        $this->sheet()->call('moveDown', $this->freezer->id);

        $this->assertSame(1, $this->freezer->refresh()->position);
        $this->assertSame(0, $this->fridge->refresh()->position);
    }

    public function test_the_first_cannot_go_up_nor_the_last_down(): void
    {
        $this->sheet()->call('moveUp', $this->fridge->id)->call('moveDown', $this->pantry->id);

        $this->assertSame([], $this->operationTypes());
    }

    public function test_reordering_numbers_places_with_equal_positions(): void
    {
        $this->fridge->update(['position' => 0]);
        $this->freezer->update(['position' => 0]);
        $this->pantry->update(['position' => 0]);

        // Order by position, name, id: Cupboard, Freezer, Fridge.
        $this->sheet()->call('moveDown', $this->pantry->id);

        $positions = Place::where('household_id', $this->household->id)->pluck('position', 'name')->all();
        $this->assertSame(['Freezer' => 0, 'Cupboard' => 1, 'Fridge' => 2], $positions);
    }

    public function test_deleting_a_place_asks_for_confirmation_in_the_styled_sheet(): void
    {
        $html = $this->sheet()->html();

        $this->assertStringNotContainsString('wire:confirm', $html);
        $this->assertStringContainsString('comelo-confirm', $html);
        $this->assertStringContainsString('id="delete-place-'.$this->pantry->id.'-title"', $html);
        $this->assertStringContainsString('Delete Cupboard? Only an empty place can be deleted.', $html);
        $this->assertStringContainsString('data-test="confirm-delete-place"', $html);
        $this->assertStringContainsString('wire:click="delete(\''.$this->pantry->id.'\')"', $html);
    }

    public function test_delete_empty_place(): void
    {
        $this->sheet()
            ->call('delete', $this->pantry->id)
            ->assertDispatched('pantry-changed')
            ->assertSet('notice', null);

        $this->assertSame(['place.delete'], $this->operationTypes());
        $this->assertSoftDeleted($this->pantry);
    }

    public function test_deleting_a_place_with_items_shows_the_contract_reason(): void
    {
        $product = Product::factory()->create(['household_id' => $this->household->id]);
        Item::factory()->create([
            'household_id' => $this->household->id, 'product_id' => $product->id, 'place_id' => $this->fridge->id, 'count' => 1,
        ]);

        $this->sheet()
            ->call('delete', $this->fridge->id)
            ->assertSet('open', true)
            ->assertSee('Fridge')
            ->assertSee('This place still has products: move or use them first.');

        $this->assertNull($this->fridge->refresh()->deleted_at);
        $this->assertSame(['place.delete'], $this->operationTypes());
    }

    public function test_the_reason_is_translated(): void
    {
        $this->app->setLocale('it');
        $product = Product::factory()->create(['household_id' => $this->household->id]);
        Item::factory()->create([
            'household_id' => $this->household->id, 'product_id' => $product->id, 'place_id' => $this->fridge->id, 'count' => 1,
        ]);

        $this->sheet()->call('delete', $this->fridge->id)
            ->assertSee('In questo posto ci sono ancora prodotti: spostali o usali prima.');
    }

    public function test_places_of_other_households_cannot_be_touched(): void
    {
        $other = Household::factory()->create();
        $foreign = $this->place('Foreign', 'pantry', 0, $other);

        $this->sheet()
            ->call('startEdit', $foreign->id)
            ->assertSet('editing', null)
            ->call('delete', $foreign->id)
            ->call('moveUp', $foreign->id);

        $this->assertSame([], $this->operationTypes());
        $this->assertNull($foreign->refresh()->deleted_at);
    }

    public function test_tampered_values_give_field_errors(): void
    {
        $this->sheet()
            ->call('startCreate')
            ->set('name', ['x'])
            ->set('type', ['y'])
            ->call('save')
            ->assertHasErrors(['name', 'type'])
            ->call('startEdit', ['z'])
            ->call('moveUp', ['z'])
            ->call('delete', ['z']);

        $this->assertSame([], $this->operationTypes());
    }

    public function test_a_person_who_left_the_household_changes_nothing(): void
    {
        $this->actingAs($this->user);
        $component = Livewire::test('pantry.places', ['householdId' => $this->household->id])->call('openForm');
        $this->household->members()->detach($this->user->id);

        $component->call('delete', $this->pantry->id)->assertDispatched('pantry-changed');

        $this->assertNull($this->pantry->refresh()->deleted_at);
    }
}
