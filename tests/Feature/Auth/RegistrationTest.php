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
            ->assertRedirect(route('home', absolute: false));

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
        ])->assertRedirect(route('home', absolute: false));

        Notification::assertNothingSent();
    }

    public function test_registration_is_refused_when_closed(): void
    {
        config(['comelo.registration_open' => false]);

        $this->post(route('register.store'), [
            'name' => 'Giulia',
            'email' => 'giulia@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertForbidden();

        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_registration_saves_the_browser_timezone(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Giulia',
            'email' => 'giulia@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'timezone' => 'Europe/Rome',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Europe/Rome', User::where('email', 'giulia@example.com')->sole()->timezone);
    }

    public function test_registration_stores_a_browser_timezone_alias_under_its_current_name(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Ravi',
            'email' => 'ravi@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'timezone' => 'Asia/Calcutta',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Asia/Kolkata', User::where('email', 'ravi@example.com')->sole()->timezone);
    }

    public function test_registration_falls_back_to_utc_for_a_missing_or_invalid_timezone(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Giulia',
            'email' => 'giulia@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'timezone' => 'Mars/Base',
        ])->assertSessionHasNoErrors();

        $this->assertSame('UTC', User::where('email', 'giulia@example.com')->sole()->timezone);

        auth()->logout();

        $this->post(route('register.store'), [
            'name' => 'Marco',
            'email' => 'marco@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasNoErrors();

        $this->assertSame('UTC', User::where('email', 'marco@example.com')->sole()->timezone);
    }

    public function test_registration_form_carries_the_timezone_field(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('name="timezone"', false)
            ->assertSee('resolvedOptions().timeZone', false);
    }

    public function test_access_pages_are_free_of_flux_controls(): void
    {
        foreach (['login', 'register', 'password.request'] as $name) {
            $html = $this->get(route($name))->assertOk()->getContent();

            $this->assertStringNotContainsString('<flux:', $html);
            $this->assertDoesNotMatchRegularExpression('/\bflux[-:\w]*/i', $html, $name);
            $this->assertSame(1, substr_count($html, '<main'), $name);
            $this->assertSame(1, substr_count($html, '<h1'), $name);
        }
    }
}
