<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use Tests\TestCase;

class TwoFactorChallengeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyFeature(Features::twoFactorAuthentication());
    }

    public function test_two_factor_challenge_redirects_to_login_when_not_authenticated(): void
    {
        $response = $this->get(route('two-factor.login'));

        $response->assertRedirect(route('login'));
    }

    public function test_two_factor_challenge_can_be_rendered(): void
    {
        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);

        $user = User::factory()->withTwoFactor()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('two-factor.login'));
    }

    private function challengedSession(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->withSession(['login.id' => $user->getKey(), 'login.remember' => false]);
    }

    public function test_challenge_shows_the_code_field_by_default(): void
    {
        $this->challengedSession();

        $html = $this->get(route('two-factor.login'))->assertOk()
            ->assertSee('name="code"', false)
            ->assertDontSee('name="recovery_code"', false)
            ->assertSee(route('two-factor.login', ['recovery' => 1]), false)
            ->getContent();

        $this->assertSame(1, substr_count($html, '<main'));
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringNotContainsString('x-cloak', $html);
    }

    public function test_challenge_shows_the_recovery_field_with_the_query_parameter(): void
    {
        $this->challengedSession();

        $html = $this->get(route('two-factor.login', ['recovery' => 1]))->assertOk()
            ->assertSee('name="recovery_code"', false)
            ->assertDontSee('name="code"', false)
            ->getContent();

        $this->assertSame(1, substr_count($html, '<main'));
        $this->assertSame(1, substr_count($html, '<h1'));
    }

    public function test_a_recovery_code_signs_in_once(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->withSession(['login.id' => $user->getKey(), 'login.remember' => false])
            ->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])
            ->assertRedirect(config('fortify.home'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotContains('recovery-code-1', $user->fresh()->recoveryCodes());

        auth()->logout();

        $this->withSession(['login.id' => $user->getKey(), 'login.remember' => false])
            ->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])
            ->assertRedirect(route('two-factor.login'));
        $this->assertGuest();
    }

    public function test_a_recovery_code_used_meanwhile_by_another_request_is_refused(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $used = false;

        // The other request uses the code after this one loaded the user, before it replaces the code.
        User::retrieved(function (User $retrieved) use ($user, &$used): void {
            if ($used || $retrieved->id !== $user->id) {
                return;
            }

            $used = true;
            User::find($user->id)->replaceRecoveryCode('recovery-code-1');
        });

        $this->withSession(['login.id' => $user->getKey(), 'login.remember' => false])
            ->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])
            ->assertRedirect(route('two-factor.login'));

        $this->assertGuest();
    }

    public function test_a_refused_recovery_code_returns_to_recovery_mode_with_the_error(): void
    {
        $this->challengedSession();

        $this->post(route('two-factor.login.store'), ['recovery_code' => 'wrong'])
            ->assertRedirect(route('two-factor.login'));

        $this->get(route('two-factor.login'))->assertOk()
            ->assertSee('name="recovery_code"', false)
            ->assertDontSee('name="code"', false)
            ->assertSee('comelo-field__error', false);
    }
}
