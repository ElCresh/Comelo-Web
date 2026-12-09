<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Features;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyFeature(Features::twoFactorAuthentication());

        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);

        // The page was opened after a password confirmation; the tests below that need an old one travel in time.
        session(['auth.password_confirmed_at' => time()]);
    }

    public function test_security_settings_page_can_be_rendered(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('settings.security'))
            ->assertOk()
            ->assertSee('Two-factor authentication')
            ->assertSee('Enable 2FA');
    }

    public function test_security_settings_page_requires_password_confirmation_when_enabled(): void
    {
        $user = User::factory()->create();
        session()->forget('auth.password_confirmed_at');

        $response = $this->actingAs($user)
            ->get(route('settings.security'));

        $response->assertRedirect(route('password.confirm'));
    }

    public function test_security_settings_page_renders_without_two_factor_when_feature_is_disabled(): void
    {
        config(['fortify.features' => []]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('settings.security'))
            ->assertOk()
            ->assertSee('Update password')
            ->assertDontSee('Two-factor authentication');
    }

    public function test_two_factor_authentication_disabled_when_confirmation_abandoned_between_requests(): void
    {
        $user = User::factory()->create();

        $user->forceFill([
            'two_factor_secret' => encrypt('test-secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['code1', 'code2'])),
            'two_factor_confirmed_at' => null,
        ])->save();

        $this->actingAs($user);

        $component = Livewire::test('pages::settings.security');

        $component->assertSet('twoFactorEnabled', false);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
        ]);
    }

    public function test_password_can_be_updated(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('password'),
        ]);

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.security')
            ->set('current_password', 'password')
            ->set('password', 'new-password')
            ->set('password_confirmation', 'new-password')
            ->call('updatePassword');

        $response->assertHasNoErrors();

        $this->assertTrue(Hash::check('new-password', $user->refresh()->password));
    }

    public function test_correct_password_must_be_provided_to_update_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('password'),
        ]);

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.security')
            ->set('current_password', 'wrong-password')
            ->set('password', 'new-password')
            ->set('password_confirmation', 'new-password')
            ->call('updatePassword');

        $response->assertHasErrors(['current_password']);
    }

    private function startSetup(User $user)
    {
        $this->actingAs($user);

        return Livewire::test('pages::settings.security')->call('startTwoFactorSetup');
    }

    public function test_two_factor_is_enabled_with_a_valid_code(): void
    {
        $user = User::factory()->create();

        $component = $this->startSetup($user);

        $user->refresh();
        $component->assertSet('settingUp', true);
        $this->assertNull($user->two_factor_confirmed_at);

        $code = app(Google2FA::class)->getCurrentOtp(decrypt($user->two_factor_secret));

        $component->set('code', $code)
            ->call('confirmTwoFactor')
            ->assertHasNoErrors()
            ->assertSet('twoFactorEnabled', true)
            ->assertSet('settingUp', false);

        $this->assertNotNull($user->refresh()->two_factor_confirmed_at);
    }

    public function test_two_factor_is_refused_with_a_wrong_code(): void
    {
        $user = User::factory()->create();

        $this->startSetup($user)
            ->set('code', '000000')
            ->call('confirmTwoFactor')
            ->assertHasErrors(['code'])
            ->assertSet('twoFactorEnabled', false);

        $this->assertNull($user->refresh()->two_factor_confirmed_at);
    }

    public function test_recovery_codes_can_be_regenerated(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $before = $user->two_factor_recovery_codes;

        $this->actingAs($user);

        Livewire::test('pages::settings.two-factor.recovery-codes')->call('regenerateRecoveryCodes');

        $this->assertNotSame($before, $user->refresh()->two_factor_recovery_codes);
    }

    public function test_recovery_codes_are_sent_only_when_asked_for(): void
    {
        $this->actingAs(User::factory()->withTwoFactor()->create());

        Livewire::test('pages::settings.two-factor.recovery-codes')
            ->assertSet('recoveryCodes', [])
            ->assertDontSee('recovery-code-1')
            ->call('showRecoveryCodes')
            ->assertSet('recoveryCodes', ['recovery-code-1'])
            ->assertSee('recovery-code-1')
            ->call('hideRecoveryCodes')
            ->assertSet('recoveryCodes', [])
            ->assertDontSee('recovery-code-1');
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: bool, 3: bool}>
     */
    public static function sensitiveActions(): array
    {
        // component, action, the person has 2FA, the set-up is in progress
        return [
            'start the set-up' => ['pages::settings.security', 'startTwoFactorSetup', false, false],
            'confirm the set-up' => ['pages::settings.security', 'confirmTwoFactor', false, true],
            'finish the set-up' => ['pages::settings.security', 'finishSetup', false, true],
            'cancel the set-up' => ['pages::settings.security', 'cancelTwoFactorSetup', false, true],
            'disable 2FA' => ['pages::settings.security', 'disable', true, false],
            'show the recovery codes' => ['pages::settings.two-factor.recovery-codes', 'showRecoveryCodes', true, false],
            'regenerate the recovery codes' => ['pages::settings.two-factor.recovery-codes', 'regenerateRecoveryCodes', true, false],
        ];
    }

    #[DataProvider('sensitiveActions')]
    public function test_an_action_after_the_password_confirmation_expired_changes_nothing_and_asks_for_the_password(string $component, string $action, bool $withTwoFactor, bool $settingUp): void
    {
        Features::twoFactorAuthentication(['confirm' => false, 'confirmPassword' => true]);
        $user = ($withTwoFactor ? User::factory()->withTwoFactor() : User::factory())->create();
        $this->actingAs($user);

        $page = Livewire::test($component);

        if ($settingUp) {
            $page->call('startTwoFactorSetup')->set('code', '123456');
        }

        $before = $user->fresh()->only('two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at');

        $this->travel(config('auth.password_timeout') + 1)->seconds();

        $page->call($action)->assertRedirect(route('password.confirm'));

        $this->assertSame($before, $user->fresh()->only('two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at'));
        $this->assertSame(route('settings.security'), session('url.intended'));

        if ($component === 'pages::settings.two-factor.recovery-codes') {
            $page->assertSet('recoveryCodes', []);
        }
    }

    #[DataProvider('sensitiveActions')]
    public function test_an_action_just_within_the_password_timeout_runs(string $component, string $action, bool $withTwoFactor, bool $settingUp): void
    {
        Features::twoFactorAuthentication(['confirm' => false, 'confirmPassword' => true]);
        $user = ($withTwoFactor ? User::factory()->withTwoFactor() : User::factory())->create();
        $this->actingAs($user);

        $page = Livewire::test($component);

        if ($settingUp) {
            $page->call('startTwoFactorSetup');
        }

        $this->travel(config('auth.password_timeout') - 1)->seconds();

        $page->call($action)->assertNoRedirect();
    }

    public function test_no_password_confirmation_is_asked_when_the_option_is_off(): void
    {
        Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => false]);
        $this->actingAs(User::factory()->withTwoFactor()->create());
        session()->forget('auth.password_confirmed_at');

        Livewire::test('pages::settings.two-factor.recovery-codes')
            ->call('showRecoveryCodes')
            ->assertNoRedirect()
            ->assertSet('recoveryCodes', ['recovery-code-1']);
    }

    public function test_two_factor_can_be_disabled(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->actingAs($user);

        Livewire::test('pages::settings.security')
            ->assertSet('twoFactorEnabled', true)
            ->call('disable')
            ->assertSet('twoFactorEnabled', false);

        $user->refresh();
        $this->assertNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_confirmed_at);
    }

    public function test_disabling_asks_for_confirmation_in_a_sheet_not_in_the_browser(): void
    {
        $this->actingAs(User::factory()->withTwoFactor()->create())
            ->withSession(['auth.password_confirmed_at' => time()]);

        $html = $this->get(route('settings.security'))->assertOk()->getContent();

        $this->assertStringContainsString('role="dialog"', $html);
        $this->assertStringNotContainsString('wire:confirm', $html);
    }

    public function test_finishing_the_setup_without_a_valid_code_does_not_enable_two_factor(): void
    {
        $user = User::factory()->create();

        $this->startSetup($user)
            ->call('finishSetup')
            ->assertSet('twoFactorEnabled', false)
            ->assertSet('settingUp', true);

        $this->assertNull($user->refresh()->two_factor_confirmed_at);
    }

    public function test_the_two_factor_state_cannot_be_written_from_the_browser(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['twoFactorEnabled' => true, 'requiresConfirmation' => false, 'canManageTwoFactor' => true, 'settingUp' => true] as $property => $value) {
            try {
                Livewire::test('pages::settings.security')->set($property, $value);
                $this->fail("{$property} must be locked.");
            } catch (CannotUpdateLockedPropertyException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_set_up_cannot_start_when_two_factor_is_already_enabled(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $secret = $user->two_factor_secret;

        $this->actingAs($user);

        Livewire::test('pages::settings.security')
            ->call('startTwoFactorSetup')
            ->assertForbidden()
            ->assertSet('qrCodeSvg', '')
            ->assertSet('manualSetupKey', '');

        $this->assertSame($secret, $user->refresh()->two_factor_secret);
    }

    public function test_the_set_up_cannot_be_cancelled_when_none_is_in_progress(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->actingAs($user);

        Livewire::test('pages::settings.security')
            ->call('cancelTwoFactorSetup')
            ->assertForbidden();

        $this->assertNotNull($user->refresh()->two_factor_secret);
    }

    public function test_the_two_factor_actions_are_refused_when_the_feature_is_off(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->actingAs($user);

        $components = [];

        foreach (['startTwoFactorSetup', 'disable', 'cancelTwoFactorSetup', 'finishSetup'] as $action) {
            $components[$action] = Livewire::test('pages::settings.security');
        }

        config(['fortify.features' => []]);

        foreach ($components as $action => $component) {
            $component->call($action)->assertForbidden();
        }

        $this->assertNotNull($user->refresh()->two_factor_secret);
    }
}
