<?php

namespace Tests\Feature\Pantry;

use App\Domain\Households\RemoveMember;
use App\Models\Household;
use App\Models\Item;
use App\Models\Place;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PantryPageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Household $household;

    private Place $fridge;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 12, 6)->setTime(10, 0));

        $this->user = User::factory()->create();
        $this->household = Household::factory()->withOwner($this->user)->create(['last_seq' => 5]);
        $this->fridge = Place::factory()->create([
            'household_id' => $this->household->id, 'name' => 'Kitchen fridge', 'type' => 'fridge', 'position' => 0,
        ]);
    }

    private function item(string $name, ?string $expiry, array $attributes = []): Item
    {
        $product = Product::factory()->create(['household_id' => $this->household->id, 'name' => $name]);

        return Item::factory()->create($attributes + [
            'household_id' => $this->household->id,
            'product_id' => $product->id,
            'place_id' => $this->fridge->id,
            'expiry_date' => $expiry,
        ]);
    }

    public function test_guest_is_redirected_to_login_from_root(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_root_shows_showcase_and_pad(): void
    {
        $this->item('Greek yogurt', '2026-12-05');
        $this->item('Rice & beans <b>', null);
        $pantry = Place::factory()->create([
            'household_id' => $this->household->id, 'name' => '<b>Cantina</b>', 'type' => 'pantry', 'position' => 1,
        ]);

        $response = $this->actingAs($this->user)->get('/');

        $response->assertOk()
            ->assertSee('Use soon')
            ->assertSee('The whole pantry')
            ->assertSee('Greek yogurt')
            ->assertSee('Expired')
            ->assertSee('Rice &amp; beans &lt;b&gt;', false)
            ->assertSee('No date')
            ->assertSee('Kitchen fridge')
            ->assertSee('href="#place-'.$pantry->id.'"', false)
            ->assertSee('id="place-'.$pantry->id.'"', false)
            ->assertSee('data-name="greek yogurt"', false)
            ->assertSee('x-data="comeloPantry"', false)
            ->assertSee('comelo-wood-dark', false)
            ->assertSee('comelo-shelf', false)
            ->assertSee('comelo-pad', false)
            ->assertSee('href="'.config('comelo.source_url').'"', false)
            ->assertSee('&lt;b&gt;Cantina&lt;/b&gt;', false)
            ->assertDontSee('<b>Cantina</b>', false)
            ->assertSee('2 items', false);

        // Manage places is the footer button only, not a second link on the wall.
        $this->assertSame(1, substr_count($response->getContent(), '>Manage places<'));

        // The item without a date is in the pad but not in the showcase.
        $this->assertSame(1, substr_count($response->getContent(), '>Rice &amp; beans'));
        $this->assertSame(2, substr_count($response->getContent(), '>Greek yogurt'));

        $this->assertSame($this->household->id, $this->user->fresh()->web_household_id);
    }

    public function test_root_is_translated(): void
    {
        $this->user->update(['locale' => 'it']);
        $this->item('Yogurt', '2026-12-05');

        $this->actingAs($this->user)->get('/')->assertOk()
            ->assertSee('Da consumare a breve')
            ->assertSee('Tutta la dispensa')
            ->assertSee('Scaduto')
            ->assertSee('1 elemento', false);
    }

    public function test_dashboard_redirects_to_root(): void
    {
        $this->actingAs($this->user)->get('/dashboard')->assertRedirect('/');
    }

    public function test_user_without_household_sees_the_empty_page(): void
    {
        $this->actingAs(User::factory()->create())->get('/')
            ->assertOk()
            ->assertSee('You are not in a household yet')
            ->assertDontSee('Kitchen fridge')
            ->assertDontSee('The whole pantry');
    }

    public function test_check_for_changes_reloads_only_when_cursor_moved(): void
    {
        $this->item('Milk', '2026-12-07');
        $this->actingAs($this->user);

        $page = Livewire::test('pages::pantry')
            ->assertSet('cursor', 5)
            ->assertSee('Milk');

        // A change that did not move the cursor is not loaded.
        $this->item('Butter', '2026-12-08');
        $page->call('checkForChanges')->assertDontSee('Butter')->assertSet('cursor', 5);

        $this->household->forceFill(['last_seq' => 6])->save();
        $page->call('checkForChanges')->assertSee('Butter')->assertSet('cursor', 6);
    }

    public function test_removed_member_sees_nothing_of_the_old_household(): void
    {
        $this->item('Milk', '2026-12-07');
        $other = User::factory()->create();
        $this->household->members()->attach($other->id, ['role' => 'member', 'joined_at' => now()]);
        $this->actingAs($this->user);

        $page = Livewire::test('pages::pantry')->assertSee('Milk');

        app(RemoveMember::class)($this->household, $this->user);

        $page->call('checkForChanges')
            ->assertDontSee('Milk')
            ->assertDontSee('Kitchen fridge')
            ->assertSee('You are not in a household yet')
            ->assertSet('cursor', 0);

        $this->get('/')->assertOk()->assertDontSee('Milk')->assertDontSee('Kitchen fridge');
    }

    public function test_deleted_household_is_left_on_the_next_check(): void
    {
        $this->item('Milk', '2026-12-07');
        $this->actingAs($this->user);

        $page = Livewire::test('pages::pantry')->assertSee('Milk');

        $this->household->delete();

        $page->call('checkForChanges')->assertDontSee('Milk')->assertSee('You are not in a household yet');
    }
}
