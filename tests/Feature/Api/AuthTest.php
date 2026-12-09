<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Hashing\HashManager;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\AssertsContract;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use AssertsContract, RefreshDatabase;

    private function registration(array $overrides = []): array
    {
        return [
            'name' => 'Giulia',
            'email' => 'giulia@example.com',
            'password' => 'correct horse battery',
            'device_name' => 'Pixel 8',
            ...$overrides,
        ];
    }

    public function test_register_creates_account_household_and_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->registration());

        $response->assertCreated()
            ->assertJsonPath('user.name', 'Giulia')
            ->assertJsonPath('user.email', 'giulia@example.com');
        $this->assertMatchesContract($response, 'post', '/auth/register');

        $user = User::where('email', 'giulia@example.com')->sole();
        $this->assertSame('en', $user->locale);
        $this->assertSame('Pixel 8', $user->tokens()->sole()->name);

        $households = $user->households()->get();
        $this->assertCount(1, $households);
        $household = $households->first();
        $this->assertSame('My home', $household->name);
        $this->assertSame('owner', $household->pivot->role);

        $places = $household->places()->orderBy('position')->get();
        $this->assertSame(['fridge', 'freezer', 'pantry'], $places->pluck('type')->all());
        $this->assertSame(['Fridge', 'Freezer', 'Pantry'], $places->pluck('name')->all());
        $this->assertSame([0, 1, 2], $places->pluck('position')->all());
        $this->assertSame([1, 2, 3], $places->pluck('seq')->all());
        $this->assertSame(3, $household->fresh()->last_seq);

        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$response->json('token')])
            ->assertOk()
            ->assertJsonPath('email', 'giulia@example.com');
    }

    public function test_register_in_italian_names_household_casa_mia(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registration(), ['Accept-Language' => 'it'])
            ->assertCreated();

        $user = User::where('email', 'giulia@example.com')->sole();
        $this->assertSame('it', $user->locale);

        $household = $user->households()->sole();
        $this->assertSame('Casa mia', $household->name);
        $this->assertSame(
            ['Frigo', 'Freezer', 'Dispensa'],
            $household->places()->orderBy('position')->pluck('name')->all(),
        );
    }

    public function test_register_rejects_a_taken_email(): void
    {
        User::factory()->create(['email' => 'giulia@example.com']);

        $response = $this->postJson('/api/v1/auth/register', $this->registration(['email' => 'Giulia@Example.com']));

        $response->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->assertMatchesContract($response, 'post', '/auth/register');
    }

    public function test_register_rejects_an_email_without_a_real_domain(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->registration(['email' => 'play@local']));

        $response->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->assertDatabaseMissing('users', ['email' => 'play@local']);
    }

    public function test_register_rejects_a_taken_email_in_italian(): void
    {
        User::factory()->create(['email' => 'giulia@example.com']);

        $this->postJson('/api/v1/auth/register', $this->registration(), ['Accept-Language' => 'it'])
            ->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'Il valore del campo email è già utilizzato.');
    }

    public function test_register_validates_against_the_contract(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->registration(['password' => 'short', 'extra' => true]));

        $response->assertStatus(422)->assertJsonValidationErrors(['password', 'extra']);
        $this->assertSame(0, User::count());
    }

    public function test_closed_registration_without_invitation_is_403(): void
    {
        config(['comelo.registration_open' => false]);

        $response = $this->postJson('/api/v1/auth/register', $this->registration());

        $response->assertForbidden()->assertJson(['error' => 'registration_closed']);
        $this->assertMatchesContract($response, 'post', '/auth/register');
        $this->assertSame(0, User::count());
    }

    public function test_closed_registration_with_an_unknown_invitation_is_403(): void
    {
        config(['comelo.registration_open' => false]);

        $this->postJson('/api/v1/auth/register', $this->registration(['invitation_token' => 'Zk3vQ9tLw2XbN7cRfY4mHs8JdAe5UgPi']))
            ->assertForbidden()
            ->assertJson(['error' => 'registration_closed']);
        $this->assertSame(0, User::count());
    }

    public function test_token_is_issued_for_valid_credentials(): void
    {
        $user = User::factory()->create(['email' => 'giulia@example.com']);

        $response = $this->postJson('/api/v1/auth/token', [
            'email' => 'Giulia@example.com',
            'password' => 'password',
            'device_name' => 'Pixel 8',
        ]);

        $response->assertOk()->assertJsonPath('user.id', $user->id);
        $this->assertMatchesContract($response, 'post', '/auth/token');
        $this->assertSame('Pixel 8', $user->tokens()->sole()->name);
    }

    public function test_token_rejects_wrong_credentials(): void
    {
        $user = User::factory()->create();

        $response = $this->postJson('/api/v1/auth/token', [
            'email' => $user->email,
            'password' => 'wrong',
            'device_name' => 'Pixel 8',
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->assertArrayNotHasKey('error', $response->json());
        $this->assertMatchesContract($response, 'post', '/auth/token');
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_an_unknown_email_gets_the_same_answer_as_a_wrong_password_after_a_password_check(): void
    {
        $user = User::factory()->create();
        $attempt = fn (string $email) => $this->postJson('/api/v1/auth/token', [
            'email' => $email,
            'password' => 'wrong',
            'device_name' => 'Pixel 8',
        ]);

        $wrongPassword = $attempt($user->email)->assertStatus(422);

        // The password is checked also when nobody has the email, so the time does not tell them apart.
        // Hashing settings no other test uses, so the dummy hash kept by the process is a new one.
        config(['hashing.bcrypt.rounds' => 6]);
        $hasher = new class($this->app) extends HashManager
        {
            public array $calls = ['check' => 0, 'make' => 0];

            public function check($value, $hashedValue, array $options = []): bool
            {
                $this->calls['check']++;

                return parent::check($value, $hashedValue, $options);
            }

            public function make($value, array $options = []): string
            {
                $this->calls['make']++;

                return parent::make($value, $options);
            }
        };
        Hash::swap($hasher);

        $unknownEmail = $attempt('nobody@example.com')->assertStatus(422);
        $attempt('nobody-else@example.com')->assertStatus(422);

        // The hash checked against is made once, not at every attempt.
        $this->assertSame(['check' => 2, 'make' => 1], $hasher->calls);
        $this->assertSame($wrongPassword->json(), $unknownEmail->json());
    }

    public function test_token_requires_two_factor_code(): void
    {
        $google2fa = new Google2FA;
        $secret = $google2fa->generateSecretKey();
        $user = User::factory()->withTwoFactor()->create(['two_factor_secret' => encrypt($secret)]);
        $credentials = ['email' => $user->email, 'password' => 'password', 'device_name' => 'Pixel 8'];

        $response = $this->postJson('/api/v1/auth/token', $credentials);

        $response->assertStatus(422)
            ->assertJson(['error' => 'two_factor_required'])
            ->assertJsonValidationErrors(['two_factor_code']);
        $this->assertMatchesContract($response, 'post', '/auth/token');
        $this->assertSame(0, $user->tokens()->count());

        $this->postJson('/api/v1/auth/token', [...$credentials, 'two_factor_code' => '000000x'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['two_factor_code']);

        $response = $this->postJson('/api/v1/auth/token', [...$credentials, 'two_factor_code' => $google2fa->getCurrentOtp($secret)]);

        $response->assertOk();
        $this->assertMatchesContract($response, 'post', '/auth/token');
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_token_accepts_a_recovery_code_once(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $credentials = ['email' => $user->email, 'password' => 'password', 'device_name' => 'Pixel 8'];

        $this->postJson('/api/v1/auth/token', [...$credentials, 'two_factor_code' => 'recovery-code-1'])
            ->assertOk();

        $this->postJson('/api/v1/auth/token', [...$credentials, 'two_factor_code' => 'recovery-code-1'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['two_factor_code']);

        $this->assertSame(1, $user->tokens()->count());
        $this->assertNotContains('recovery-code-1', $user->fresh()->recoveryCodes());
    }

    public function test_token_refuses_a_recovery_code_used_meanwhile_by_another_request(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $credentials = ['email' => $user->email, 'password' => 'password', 'device_name' => 'Pixel 8'];
        $used = false;

        // The other request uses the code after this one loaded the user, before it replaces the code.
        User::retrieved(function (User $retrieved) use ($user, &$used): void {
            if ($used || $retrieved->id !== $user->id) {
                return;
            }

            $used = true;
            User::find($user->id)->replaceRecoveryCode('recovery-code-1');
        });

        $this->postJson('/api/v1/auth/token', [...$credentials, 'two_factor_code' => 'recovery-code-1'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['two_factor_code']);

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_sign_out_revokes_only_this_token(): void
    {
        $user = User::factory()->create();
        $this_token = $user->createToken('Pixel 8')->plainTextToken;
        $other_token = $user->createToken('Tablet')->plainTextToken;

        $response = $this->deleteJson('/api/v1/auth/token', [], ['Authorization' => 'Bearer '.$this_token]);

        $response->assertNoContent();
        $this->assertMatchesContract($response, 'delete', '/auth/token');

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$this_token])->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$other_token])->assertOk();
    }
}
