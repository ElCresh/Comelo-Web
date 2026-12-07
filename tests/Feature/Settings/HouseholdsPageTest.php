<?php

namespace Tests\Feature\Settings;

use App\Models\Household;
use App\Models\Place;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class HouseholdsPageTest extends TestCase
{
    use RefreshDatabase;

    private function household(User $owner, string $name): Household
    {
        return Household::factory()->withOwner($owner)->state(['name' => $name])->create();
    }

    public function test_the_page_has_one_main_one_heading_and_the_menu_marked(): void
    {
        $this->actingAs(User::factory()->create());

        $html = $this->get(route('settings.households'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, '<main'));
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('/href="[^"]*settings\/households"[^>]*aria-current="page"/', $html);
        $this->assertStringNotContainsString('flux', $html);
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get(route('settings.households'))->assertRedirect(route('login'));
    }

    public function test_the_list_shows_role_and_counts_and_escapes_names(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $mine = $this->household($user, '<b>Casa</b>');
        $theirs = $this->household($other, 'Seaside');
        $theirs->members()->attach($user->id, ['role' => 'member', 'joined_at' => now()]);
        $theirs->members()->attach(User::factory()->create()->id, ['role' => 'member', 'joined_at' => now()]);
        Place::factory()->count(3)->create(['household_id' => $theirs->id]);
        $this->household($other, 'Not mine');

        $this->actingAs($user);

        $component = Livewire::test('pages::settings.households')
            ->assertSee('&lt;b&gt;Casa&lt;/b&gt;', false)
            ->assertDontSee('<b>Casa</b>', false)
            ->assertSee('Seaside')
            ->assertSee('Owner')
            ->assertSee('Member')
            ->assertSee('3 members')
            ->assertSee('3 places')
            ->assertSee('1 member')
            ->assertSee('0 places')
            ->assertDontSee('Not mine');

        $html = $component->html();
        $this->assertStringContainsString(route('settings.household', $mine->id), $html);
        $this->assertStringContainsString(route('settings.household', $theirs->id), $html);
    }

    public function test_a_new_household_gets_the_three_places_in_the_language_of_the_account(): void
    {
        $user = User::factory()->create(['locale' => 'it']);

        $this->actingAs($user);

        Livewire::test('pages::settings.households')
            ->set('name', 'Casa al mare')
            ->call('create')
            ->assertHasNoErrors();

        $household = $user->households()->where('name', 'Casa al mare')->firstOrFail();

        $this->assertSame('owner', $household->pivot->role);
        $this->assertSame(['Frigo', 'Freezer', 'Dispensa'], $household->places()->orderBy('position')->pluck('name')->all());
    }

    public function test_the_new_household_sentence_names_the_places_it_creates(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('settings.households'))->assertOk()->assertSee('It starts with these places: Fridge, Freezer, Pantry.');

        $this->actingAs(User::factory()->create(['locale' => 'it']));
        $this->get(route('settings.households'))->assertOk()->assertSee('Parte con questi posti: Frigo, Freezer, Dispensa.');
    }

    public function test_creating_a_household_opens_it(): void
    {
        $user = User::factory()->create(['locale' => 'en']);

        $this->actingAs($user);

        $component = Livewire::test('pages::settings.households')
            ->set('name', 'Holiday house')
            ->call('create');

        $household = $user->households()->where('name', 'Holiday house')->firstOrFail();

        $component->assertRedirect(route('settings.household', $household->id));
        $this->assertSame(['Fridge', 'Freezer', 'Pantry'], $household->places()->orderBy('position')->pluck('name')->all());
    }

    public function test_a_name_the_contract_refuses_is_shown_on_its_field(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test('pages::settings.households')
            ->set('name', '   ')
            ->call('create')
            ->assertHasErrors('name');

        Livewire::test('pages::settings.households')
            ->set('name', str_repeat('a', 101))
            ->call('create')
            ->assertHasErrors('name');

        $this->assertSame(0, $user->households()->count());
    }
}
