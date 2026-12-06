<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Features;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyFeature(Features::registration());
    }

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get(route('register'));

        $response->assertOk();
    }

    public function test_new_users_can_register(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'John Doe',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticated();
    }

    public function test_registration_creates_the_household(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Giulia',
            'email' => 'giulia@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ], ['Accept-Language' => 'it-IT,it;q=0.9'])->assertSessionHasNoErrors();

        $user = User::where('email', 'giulia@example.com')->sole();
        $this->assertSame('it', $user->locale);

        $household = $user->households()->sole();
        $this->assertSame('Casa mia', $household->name);
        $this->assertSame('owner', $household->pivot->role);
        $this->assertSame(
            ['Frigo', 'Freezer', 'Dispensa'],
            $household->places()->orderBy('position')->pluck('name')->all(),
        );
    }

    public function test_registration_sends_no_verification_email_when_verification_is_off(): void
    {
        Notification::fake();

        $this->post(route('register.store'), [
            'name' => 'Giulia',
            'email' => 'giulia@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        Notification::assertNothingSent();
    }

    public function test_registration_is_refused_when_closed(): void
    {
        config(['entro.registration_open' => false]);

        $this->post(route('register.store'), [
            'name' => 'Giulia',
            'email' => 'giulia@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertForbidden();

        $this->assertGuest();
        $this->assertSame(0, User::count());
    }
}
