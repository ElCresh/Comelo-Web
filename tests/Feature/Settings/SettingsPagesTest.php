<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SettingsPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_old_profile_address_moves_permanently_to_the_account(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/settings/profile')->assertStatus(301)->assertRedirect('/settings/account');
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        foreach (['', '/account', '/security', '/appearance', '/preferences'] as $path) {
            $this->get('/settings'.$path)->assertRedirect(route('login'));
        }
    }

    public function test_the_index_shows_the_menu_and_the_account_section(): void
    {
        $this->actingAs(User::factory()->create(['name' => 'Giulia Rossi']));

        $html = $this->get(route('settings'))->assertOk()->getContent();

        $this->assertStringContainsString('comelo-settings-menu', $html);
        $this->assertStringContainsString('comelo-settings--index', $html);
        $this->assertStringContainsString('Giulia Rossi', $html);
        $this->assertSame(1, substr_count($html, '<main'));
        $this->assertSame(1, substr_count($html, '<h1'));
    }

    public function test_no_page_has_flux_controls_and_each_has_the_menu_marked(): void
    {
        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()]);

        foreach (['settings', 'settings.account', 'settings.security', 'settings.appearance', 'settings.preferences'] as $name) {
            $html = $this->get(route($name))->assertOk()->getContent();

            $this->assertStringNotContainsString('<flux:', $html, $name);
            $this->assertDoesNotMatchRegularExpression('/\bflux[-:\w]*/i', $html, $name);

            if ($name !== 'settings') {
                $this->assertSame(1, substr_count($html, 'aria-current="page"'), $name);
            }
        }
    }

    public function test_a_section_goes_back_to_the_settings_menu_on_the_phone(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('settings.account'))
            ->assertSee('‹')
            ->assertSee('href="'.url('/settings').'"', false);

        $this->get(route('settings'))->assertSee('href="'.url('/').'"', false);
    }

    /**
     * Livewire brings Alpine with it: the settings layout needs no Flux script for the switch and the sheets.
     */
    #[DataProvider('pages')]
    public function test_the_pages_load_the_livewire_and_alpine_script_without_flux(string $name): void
    {
        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()]);

        $html = $this->get(route($name))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<script src="[^"]*livewire[^"]*\/livewire\.js[^"]*"/', $html, $name);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function pages(): array
    {
        return array_combine(
            $names = ['settings', 'settings.account', 'settings.security', 'settings.appearance', 'settings.preferences'],
            array_map(fn (string $name) => [$name], $names),
        );
    }

    public function test_the_pantry_settings_link_goes_to_the_index(): void
    {
        $this->actingAs(User::factory()->create());

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('href="'.route('settings').'"', $html);
        // The pantry script registers its Alpine data on the Alpine that Livewire loads.
        $this->assertMatchesRegularExpression('/<script src="[^"]*\/livewire\.js/', $html);
    }

    public function test_the_old_route_names_are_gone(): void
    {
        foreach (['profile.edit', 'security.edit', 'appearance.edit'] as $name) {
            $this->assertFalse(Route::has($name), $name);
        }
    }

    public function test_the_index_marks_account_current_only_beside_its_sheet(): void
    {
        $this->actingAs(User::factory()->create());

        $html = $this->get(route('settings'))->assertOk()->getContent();

        $this->assertStringContainsString('data-wide-current', $html);
        $this->assertStringContainsString('min-width: 48rem', $html);
        $this->assertStringNotContainsString('aria-current="page"', $html);
    }

    public function test_the_default_livewire_layout_exists(): void
    {
        $this->assertTrue(view()->exists(config('livewire.component_layout')));
    }
}
