<?php

namespace Tests\Feature\Pantry;

use App\Models\Household;
use App\Models\Place;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class HouseholdSwitchTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Household $first;

    private Household $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->first = Household::factory()->withOwner($this->user)->state(['name' => 'Casa Rossi'])->create();
        $this->second = Household::factory()->state(['name' => 'Casa al mare'])->create();
        $this->second->members()->attach($this->user->id, ['role' => 'member', 'joined_at' => now()->addDay()]);

        Place::factory()->create(['household_id' => $this->first->id, 'name' => 'Rossi fridge', 'type' => 'fridge', 'position' => 0]);
        Place::factory()->create(['household_id' => $this->second->id, 'name' => 'Sea cupboard', 'type' => 'pantry', 'position' => 0]);
    }

    public function test_the_switcher_is_hidden_with_one_household(): void
    {
        $this->second->members()->detach($this->user->id);

        $this->actingAs($this->user)->get('/')->assertOk()
            ->assertSee('Rossi fridge')
            ->assertDontSeeHtml('data-test="household-switcher"')
            ->assertDontSeeHtml('comelo-bar--switcher');
    }

    public function test_the_switcher_is_a_labelled_control_with_two_households(): void
    {
        $html = $this->actingAs($this->user)->get('/')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<label[^>]*for="household-switcher"[^>]*>.*Household.*<\/label>/s', $html);
        $this->assertStringContainsString('id="household-switcher"', $html);
        $this->assertStringContainsString('Casa Rossi', $html);
        $this->assertStringContainsString('Casa al mare', $html);
        // On a phone the bar moves the switcher next to the search so the title keeps its room.
        $this->assertMatchesRegularExpression('/<header[^>]*class="[^"]*comelo-bar--switcher/', $html);
    }

    public function test_switching_updates_the_remembered_household_and_the_page(): void
    {
        $this->actingAs($this->user);

        Livewire::test('pages::pantry')
            ->assertSee('Rossi fridge')
            ->call('switchHousehold', $this->second->id)
            ->assertSee('Sea cupboard')
            ->assertDontSee('Rossi fridge')
            ->assertSet('householdId', $this->second->id);

        $this->assertSame($this->second->id, $this->user->fresh()->web_household_id);
    }

    public function test_another_household_is_a_404_and_changes_nothing(): void
    {
        $foreign = Household::factory()->create();
        $this->actingAs($this->user);

        $page = Livewire::test('pages::pantry')->call('switchHousehold', $foreign->id);

        $page->assertNotFound();
        $this->assertSame($this->first->id, $this->user->fresh()->web_household_id);
    }

    public function test_a_malformed_id_is_a_404(): void
    {
        $this->actingAs($this->user);

        Livewire::test('pages::pantry')->call('switchHousehold', 'not-an-id')->assertNotFound();
    }

    public function test_the_household_id_cannot_be_set_from_the_browser(): void
    {
        $this->actingAs($this->user);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test('pages::pantry')->set('householdId', $this->second->id);
    }

    public function test_the_settings_link_leads_to_the_settings(): void
    {
        $this->actingAs($this->user)->get('/')
            ->assertSee('href="'.route('settings').'"', false)
            ->assertSee('aria-label="Settings"', false);
    }

    public function test_the_empty_page_creates_a_household_with_the_three_places(): void
    {
        $user = User::factory()->create(['locale' => 'en']);
        $this->actingAs($user);

        Livewire::test('pages::pantry')
            ->assertSee('You are not in a household yet')
            ->assertSee('Create a household')
            ->set('name', 'Our home')
            ->call('createHousehold')
            ->assertDontSee('You are not in a household yet')
            ->assertSee('Fridge')
            ->assertSee('Freezer');

        $household = $user->households()->firstOrFail();
        $this->assertSame('Our home', $household->name);
        $this->assertSame(['fridge', 'freezer', 'pantry'], $household->places()->orderBy('position')->pluck('type')->all());
        $this->assertSame('owner', $household->pivot->role);
        $this->assertSame($household->id, $user->fresh()->web_household_id);
    }

    public function test_the_empty_page_uses_a_default_name_when_none_is_typed(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test('pages::pantry')->call('createHousehold');

        $this->assertSame('My home', $user->households()->firstOrFail()->name);
    }

    public function test_a_too_long_name_is_refused_on_the_empty_page(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test('pages::pantry')->set('name', str_repeat('a', 101))->call('createHousehold')->assertHasErrors('name');

        $this->assertSame(0, $user->households()->count());
    }

    public function test_the_empty_page_does_not_name_the_product_in_hardcoded_text(): void
    {
        config(['app.name' => 'Comelo']);

        $this->actingAs(User::factory()->create())->get('/')->assertOk()
            ->assertDontSee('in the Comelo app');
    }
}
