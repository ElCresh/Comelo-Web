<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BetaBadgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_badge_is_on_by_default(): void
    {
        $this->assertTrue(config('comelo.beta'));
    }

    public function test_signed_out_pages_show_the_badge(): void
    {
        config(['comelo.beta' => true]);

        foreach (['login', 'register', 'password.request', 'privacy'] as $route) {
            $this->get(route($route))
                ->assertOk()
                ->assertSee('data-test="beta-badge"', false)
                ->assertSee('This version is still being tested');
        }
    }

    public function test_signed_in_header_shows_the_badge(): void
    {
        config(['comelo.beta' => true]);
        $this->actingAs(User::factory()->create());

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('data-test="beta-badge"', false);
    }

    public function test_badge_label_follows_the_language(): void
    {
        config(['comelo.beta' => true]);

        $this->get(route('login'), ['Accept-Language' => 'it'])
            ->assertSee('Questa versione è ancora in prova');
    }

    public function test_no_badge_when_beta_is_off(): void
    {
        config(['comelo.beta' => false]);

        $this->get(route('login'))->assertOk()->assertDontSee('data-test="beta-badge"', false);
        $this->get(route('privacy'))->assertOk()->assertDontSee('data-test="beta-badge"', false);

        $this->actingAs(User::factory()->create());
        $this->get(route('home'))->assertOk()->assertDontSee('data-test="beta-badge"', false);
    }
}
