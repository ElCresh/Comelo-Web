<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AppearancePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_choice_is_saved_on_the_account(): void
    {
        $user = User::factory()->create(['appearance' => 'system']);

        $this->actingAs($user);

        Livewire::test('pages::settings.appearance')
            ->set('appearance', 'dark')
            ->assertHasNoErrors();

        $this->assertSame('dark', $user->refresh()->appearance);
    }

    public function test_an_unknown_choice_is_refused(): void
    {
        $user = User::factory()->create(['appearance' => 'light']);

        $this->actingAs($user);

        Livewire::test('pages::settings.appearance')
            ->set('appearance', 'purple')
            ->assertHasErrors(['appearance']);

        $this->assertSame('light', $user->refresh()->appearance);
    }

    public function test_the_page_shows_the_saved_choice_and_applies_choices_at_once(): void
    {
        $this->actingAs(User::factory()->create(['appearance' => 'dark']));

        $html = $this->get(route('settings.appearance'))->assertOk()->getContent();

        $this->assertStringContainsString('comeloSetAppearance', $html);
        $this->assertMatchesRegularExpression('/value="dark"[^>]*checked/', $html);
        $this->assertSame(1, substr_count($html, '<main'));
        $this->assertSame(1, substr_count($html, '<h1'));
    }
}
