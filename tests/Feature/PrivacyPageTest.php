<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrivacyPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_sees_the_policy_in_english_by_default(): void
    {
        $this->get('/privacy')
            ->assertOk()
            ->assertSee('Privacy policy')
            ->assertSee('Open Food Facts')
            ->assertSee('href="'.route('settings.account').'"', false);
    }

    public function test_policy_follows_accept_language(): void
    {
        $this->get('/privacy', ['Accept-Language' => 'it'])
            ->assertOk()
            ->assertSee('Informativa sulla privacy')
            ->assertSee('href="'.route('settings.account').'"', false);
    }

    public function test_policy_describes_what_administrators_can_see(): void
    {
        $this->get('/privacy')
            ->assertOk()
            ->assertSee('Administrators of the service can see')
            ->assertSee('whether the person is an administrator')
            ->assertSee('quantity and shape typed in households')
            ->assertSee('without knowing which household they belong to')
            ->assertSee('Nothing is sent to Open Food Facts without a review');

        $this->get('/privacy', ['Accept-Language' => 'it'])
            ->assertOk()
            ->assertSee('Chi gestisce il servizio può vedere')
            ->assertSee('se la persona è amministratore')
            ->assertSee('la quantità e la forma della confezione scritti nelle case')
            ->assertSee('senza sapere a quale casa appartengano')
            ->assertSee('Nulla viene inviato a Open Food Facts senza una revisione');
    }

    public function test_privacy_page_says_what_is_sent_to_open_food_facts(): void
    {
        $this->get('/privacy')
            ->assertOk()
            ->assertSee('ODbL')
            ->assertSee('Last updated: 9 December 2026');

        $this->get('/privacy', ['Accept-Language' => 'it'])
            ->assertOk()
            ->assertSee('ODbL')
            ->assertSee('Ultimo aggiornamento: 9 dicembre 2026');
    }

    public function test_signed_in_person_sees_the_policy_too(): void
    {
        $this->actingAs(User::factory()->create())->get('/privacy')->assertOk()->assertSee('Privacy policy');
    }

    public function test_page_has_one_main_and_one_heading(): void
    {
        $html = $this->get('/privacy')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, '<main'));
        $this->assertSame(1, substr_count($html, '<h1'));
    }

    public function test_sign_in_pages_link_the_policy(): void
    {
        $this->get('/login')->assertOk()->assertSee('href="'.route('privacy').'"', false);
        $this->get('/register')->assertOk()->assertSee('href="'.route('privacy').'"', false);
    }
}
