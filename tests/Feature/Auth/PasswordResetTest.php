<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Features;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyFeature(Features::resetPasswords());
    }

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get(route('password.request'));

        $response->assertOk();
    }

    public function test_the_reset_link_status_is_worded_in_italian_for_an_italian_browser(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->withHeader('Accept-Language', 'it')
            ->post(route('password.request'), ['email' => $user->email])
            ->assertSessionHas('status', self::NEUTRAL_IT);
    }

    private const NEUTRAL_IT = "Se l'indirizzo è registrato, ti abbiamo inviato un'email con il link per reimpostare la password.";

    private const NEUTRAL_EN = 'If that email address has an account, we have sent it a link to reset the password.';

    public function test_an_unknown_email_gets_the_same_answer_as_a_registered_one(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.request'), ['email' => $user->email])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', self::NEUTRAL_EN);

        $this->post(route('password.request'), ['email' => 'nobody@example.com'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', self::NEUTRAL_EN);

        $this->withHeader('Accept-Language', 'it')
            ->post(route('password.request'), ['email' => 'nobody@example.com'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', self::NEUTRAL_IT);

        Notification::assertSentTimes(ResetPassword::class, 1);
    }

    public function test_a_second_request_soon_after_gets_the_same_answer_without_a_second_email(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.request'), ['email' => $user->email]);

        $this->post(route('password.request'), ['email' => $user->email])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', self::NEUTRAL_EN);

        Notification::assertSentToTimes($user, ResetPassword::class, 1);
    }

    public function test_an_invalid_email_is_still_refused(): void
    {
        $this->post(route('password.request'), ['email' => 'not-an-email'])
            ->assertSessionHasErrors('email');
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.request'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.request'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $response = $this->get(route('password.reset', $notification->token));

            $response->assertOk();

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.request'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post(route('password.update'), [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login', absolute: false));

            return true;
        });
    }
}
