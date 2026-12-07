<?php

namespace Tests\Feature\Auth;

use App\Domain\Households\CreateInvitation;
use App\Models\Household;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClosedRegistrationPageTest extends TestCase
{
    use RefreshDatabase;

    private function token(): string
    {
        $owner = User::factory()->create();
        $household = Household::factory()->withOwner($owner)->create();

        return app(CreateInvitation::class)($household, $owner)['token'];
    }

    public function test_closed_registration_hides_link_and_page(): void
    {
        config(['comelo.registration_open' => false]);

        $this->get('/login')
            ->assertOk()
            ->assertDontSee(route('register'), false);

        $this->get('/register')->assertNotFound();
    }

    public function test_open_registration_shows_the_link(): void
    {
        $this->get('/login')->assertOk()->assertSee(route('register'), false);
    }

    public function test_closed_registration_opens_with_a_valid_invitation(): void
    {
        config(['comelo.registration_open' => false]);
        $token = $this->token();

        $this->get("/invite/{$token}")->assertOk()->assertSee(route('register'), false);
        $this->get('/register')->assertOk();
    }

    public function test_closed_registration_stays_shut_after_the_invitation_expires(): void
    {
        config(['comelo.registration_open' => false]);
        $token = $this->token();

        $this->get("/invite/{$token}")->assertOk();
        $this->travel(8)->days();

        $this->get('/register')->assertNotFound();
    }

    public function test_invitation_expiring_before_submit_shows_the_error(): void
    {
        config(['comelo.registration_open' => false]);
        $token = $this->token();

        $this->from('/register')->get("/invite/{$token}");
        $this->get('/register')->assertOk();
        $this->travel(8)->days();

        $this->from('/register')->post(route('register.store'), [
            'name' => 'Marco',
            'email' => 'marco@example.com',
            'password' => 'correct horse battery',
            'password_confirmation' => 'correct horse battery',
        ])
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['email' => __('comelo.errors.registration_closed')]);

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'marco@example.com']);
    }
}
