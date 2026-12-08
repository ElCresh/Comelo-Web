<?php

namespace Tests\Feature\Web;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppearanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_dark_account_renders_dark_class(): void
    {
        $this->actingAs(User::factory()->create(['appearance' => 'dark']))
            ->get('/')->assertOk()
            ->assertSee('class="dark"', false)
            ->assertDontSee('prefers-color-scheme: dark', false);
    }

    public function test_light_account_renders_neither_class_nor_script(): void
    {
        $this->actingAs(User::factory()->create(['appearance' => 'light']))
            ->get('/')->assertOk()
            ->assertDontSee('class="dark"', false)
            ->assertDontSee('prefers-color-scheme: dark', false);
    }

    public function test_system_and_guests_get_the_media_script(): void
    {
        $this->actingAs(User::factory()->create(['appearance' => 'system']))
            ->get('/')->assertOk()
            ->assertSee('prefers-color-scheme: dark', false)
            ->assertDontSee('class="dark"', false);

        auth()->logout();

        $this->get('/login')->assertOk()->assertSee('prefers-color-scheme: dark', false);
    }

    public function test_every_layout_takes_its_class_from_the_partial(): void
    {
        foreach (glob(resource_path('views/layouts/{,*/}*.blade.php'), GLOB_BRACE) as $layout) {
            $this->assertStringNotContainsString('class="dark"', file_get_contents($layout), $layout);
        }
    }

    public function test_the_page_exposes_the_function_that_applies_the_appearance(): void
    {
        $this->get('/login')->assertSee('window.comeloSetAppearance', false);
    }

    public function test_the_appearance_is_applied_again_after_a_navigation(): void
    {
        // wire:navigate copies the attributes of the new html element, which has no "dark" class for "system".
        $this->actingAs(User::factory()->create(['appearance' => 'system']))
            ->get('/settings/households')->assertOk()
            ->assertSee("document.addEventListener('livewire:navigated', apply)", false);
    }
}
