<?php

namespace Tests\Feature\Web;

use App\Models\Household;
use App\Models\Item;
use App\Models\Place;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    private function pantryFor(User $user, ?string $expiry = null): void
    {
        $household = Household::factory()->withOwner($user)->create();
        $place = Place::factory()->create(['household_id' => $household->id, 'type' => 'fridge', 'position' => 0]);

        if ($expiry !== null) {
            $product = Product::factory()->create(['household_id' => $household->id, 'name' => 'Jam']);
            Item::factory()->create([
                'household_id' => $household->id, 'product_id' => $product->id,
                'place_id' => $place->id, 'expiry_date' => $expiry,
            ]);
        }
    }

    public function test_pages_follow_the_account_language(): void
    {
        $user = User::factory()->create(['locale' => 'it']);
        $this->pantryFor($user);

        $this->actingAs($user)->get('/', ['Accept-Language' => 'en'])->assertOk()
            ->assertSee('Tutta la dispensa');
    }

    public function test_guests_follow_accept_language(): void
    {
        $this->get('/login', ['Accept-Language' => 'it-IT'])->assertOk()->assertSee('lang="it"', false);
        $this->get('/login', ['Accept-Language' => 'fr'])->assertOk()->assertSee('lang="en"', false);
    }

    public function test_pantry_dates_follow_the_account_language(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 6)->setTime(10, 0));

        $it = User::factory()->create(['locale' => 'it']);
        $this->pantryFor($it, '2026-12-19');
        $this->actingAs($it)->get('/')->assertOk()->assertSee('19 dic 2026');

        $en = User::factory()->create(['locale' => 'en']);
        $this->pantryFor($en, '2026-12-19');
        $this->actingAs($en)->get('/')->assertOk()->assertSee('Dec 19, 2026');
    }

    public function test_livewire_updates_keep_the_account_language(): void
    {
        $user = User::factory()->create(['locale' => 'it']);
        $this->pantryFor($user);

        // A real component update: the pantry page is read as the person, then the component is
        // called through the update endpoint, as the browser does.
        $page = $this->actingAs($user)->get('/', ['Accept-Language' => 'en'])->assertOk()->getContent();
        preg_match('/wire:snapshot="([^"]+)"[^>]*wire:name="pantry\.add-product"/', $page, $found);
        $this->assertNotEmpty($found, 'add-product snapshot not found');

        $response = $this->postJson(Livewire::getUpdateUri(), [
            'components' => [[
                'snapshot' => html_entity_decode($found[1]),
                'updates' => [],
                'calls' => [['path' => '', 'method' => 'openForm', 'params' => []]],
            ]],
        ], ['Accept-Language' => 'en', 'X-Livewire' => 'true'])->assertOk();

        $this->assertStringContainsString('Aggiungi prodotto', $response->json('components.0.effects.html'));
    }
}
