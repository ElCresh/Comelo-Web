<?php

use App\Concerns\PasswordValidationRules;
use App\Concerns\RequiresRecentPasswordConfirmation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    use PasswordValidationRules, RequiresRecentPasswordConfirmation;

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public bool $passwordSaved = false;

    #[Locked]
    public bool $canManageTwoFactor;

    #[Locked]
    public bool $twoFactorEnabled;

    #[Locked]
    public bool $requiresConfirmation;

    /**
     * True from the moment the secret is created until the person confirms it (or gives up).
     */
    #[Locked]
    public bool $settingUp = false;

    public string $code = '';

    #[Locked]
    public string $qrCodeSvg = '';

    #[Locked]
    public string $manualSetupKey = '';

    /**
     * Mount the component.
     */
    public function mount(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        $this->canManageTwoFactor = Features::canManageTwoFactorAuthentication();

        if ($this->canManageTwoFactor) {
            if (Fortify::confirmsTwoFactorAuthentication() && is_null(auth()->user()->two_factor_confirmed_at)) {
                $disableTwoFactorAuthentication(auth()->user());
            }

            $this->twoFactorEnabled = auth()->user()->hasEnabledTwoFactorAuthentication();
            $this->requiresConfirmation = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');
        }
    }

    /**
     * Update the password for the currently authenticated user.
     */
    public function updatePassword(): void
    {
        try {
            $validated = $this->validate([
                'current_password' => $this->currentPasswordRules(),
                'password' => $this->passwordRules(),
            ]);
        } catch (ValidationException $e) {
            $this->reset('current_password', 'password', 'password_confirmation');

            throw $e;
        }

        Auth::user()->update([
            'password' => $validated['password'],
        ]);

        $this->reset('current_password', 'password', 'password_confirmation');

        $this->passwordSaved = true;
    }

    /**
     * Create the secret and show the code to scan.
     */
    public function startTwoFactorSetup(EnableTwoFactorAuthentication $enableTwoFactorAuthentication): void
    {
        $this->guardTwoFactor();

        if ($this->passwordConfirmationExpired()) {
            return;
        }

        // The secret of an active set-up is never loaded back into the page.
        abort_if(auth()->user()->hasEnabledTwoFactorAuthentication(), 403);

        $enableTwoFactorAuthentication(auth()->user());

        $this->reset('code');
        $this->resetErrorBag();
        $this->loadSetupData();

        $this->settingUp = true;
    }

    /**
     * Confirm two-factor authentication with a code from the authenticator app.
     */
    public function confirmTwoFactor(ConfirmTwoFactorAuthentication $confirmTwoFactorAuthentication): void
    {
        $this->guardTwoFactor();

        if ($this->passwordConfirmationExpired()) {
            return;
        }

        abort_unless($this->settingUp, 403);

        $this->validate(['code' => ['required', 'string', 'size:6']]);

        $confirmTwoFactorAuthentication(auth()->user(), $this->code);

        $this->completeSetup();
    }

    /**
     * Without the confirmation step, the secret is active as soon as it exists.
     */
    public function finishSetup(): void
    {
        $this->guardTwoFactor();

        if ($this->passwordConfirmationExpired()) {
            return;
        }

        // With the confirmation step, only a valid code (confirmTwoFactor) completes the set-up.
        if ($this->requiresConfirmation || ! $this->settingUp) {
            return;
        }

        $this->completeSetup();
    }

    private function completeSetup(): void
    {
        $this->reset('code', 'qrCodeSvg', 'manualSetupKey', 'settingUp');
        $this->resetErrorBag();

        $this->twoFactorEnabled = auth()->user()->fresh()->hasEnabledTwoFactorAuthentication();
    }

    /**
     * The two-factor actions exist only when the instance offers two-factor authentication.
     */
    private function guardTwoFactor(): void
    {
        abort_unless(Features::canManageTwoFactorAuthentication(), 403);
    }

    /**
     * Give up the set-up: the secret is removed.
     */
    public function cancelTwoFactorSetup(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        $this->guardTwoFactor();

        if ($this->passwordConfirmationExpired()) {
            return;
        }

        abort_unless($this->settingUp, 403);

        $disableTwoFactorAuthentication(auth()->user());

        $this->reset('code', 'qrCodeSvg', 'manualSetupKey', 'settingUp');
        $this->resetErrorBag();
    }

    /**
     * Disable two-factor authentication for the user.
     */
    public function disable(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        $this->guardTwoFactor();

        if ($this->passwordConfirmationExpired()) {
            return;
        }

        $disableTwoFactorAuthentication(auth()->user());

        $this->twoFactorEnabled = false;
    }

    /**
     * Load the two-factor authentication setup data for the user.
     */
    private function loadSetupData(): void
    {
        $user = auth()->user()?->fresh();

        try {
            if (! $user || ! $user->two_factor_secret) {
                throw new Exception('Two-factor setup secret is not available.');
            }

            $this->qrCodeSvg = $user->twoFactorQrCodeSvg();
            $this->manualSetupKey = decrypt($user->two_factor_secret);
        } catch (Exception) {
            $this->addError('setupData', __('Failed to fetch setup data.'));

            $this->reset('qrCodeSvg', 'manualSetupKey');
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['current_password', 'password', 'password_confirmation'], true)) {
            $this->passwordSaved = false;
        }
    }

    public function render()
    {
        return $this->view()
            ->layout('layouts::settings', ['active' => 'security'])
            ->title(__('Security'));
    }
};
?>

<main class="comelo-settings-page" x-data="{ open: false }">
    <h2 class="comelo-settings-page__title">{{ __('Security') }}</h2>

    <section class="comelo-settings-section" aria-labelledby="password-title">
        <h3 id="password-title" class="comelo-settings-section__title">{{ __('Update password') }}</h3>
        <p class="comelo-settings-section__text">{{ __('Ensure your account is using a long, random password to stay secure') }}</p>

        <form wire:submit="updatePassword" class="comelo-settings-section" novalidate>
            <x-comelo.field
                name="current_password"
                type="password"
                :label="__('Current password')"
                wire:model="current_password"
                :error="$errors->first('current_password')"
                required
                autocomplete="current-password"
            />
            <x-comelo.field
                name="password"
                type="password"
                :label="__('New password')"
                wire:model="password"
                :error="$errors->first('password')"
                required
                autocomplete="new-password"
            />
            <x-comelo.field
                name="password_confirmation"
                type="password"
                :label="__('Confirm password')"
                wire:model="password_confirmation"
                required
                autocomplete="new-password"
            />

            <div class="comelo-settings-section__actions">
                <x-comelo.button variant="primary" type="submit" data-test="update-password-button">{{ __('Save') }}</x-comelo.button>
            </div>

            <div role="status">
                @if ($passwordSaved)
                    <x-comelo.notice type="info">{{ __('Saved.') }}</x-comelo.notice>
                @endif
            </div>
        </form>
    </section>

    @if ($canManageTwoFactor)
        <section class="comelo-settings-section" aria-labelledby="two-factor-title">
            <h3 id="two-factor-title" class="comelo-settings-section__title">{{ __('Two-factor authentication') }}</h3>

            @if ($twoFactorEnabled)
                <p class="comelo-settings-section__text">{{ __('You will be prompted for a secure, random pin during login, which you can retrieve from the TOTP-supported application on your phone.') }}</p>

                <div class="comelo-settings-section__actions">
                    <x-comelo.button variant="danger" x-on:click="open = true" data-test="disable-two-factor-button">{{ __('Disable 2FA') }}</x-comelo.button>
                </div>

                <livewire:pages::settings.two-factor.recovery-codes />

                <x-comelo.confirm-sheet
                    id="disable-two-factor"
                    :title="__('Disable two-factor authentication?')"
                    :message="__('Your account will be protected by the password alone. You can enable two-factor authentication again at any time.')"
                    :confirm-label="__('Disable 2FA')"
                    danger
                    wire:click="disable"
                    x-on:click="open = false"
                    data-test="confirm-disable-two-factor-button"
                />
            @elseif ($settingUp)
                <p class="comelo-settings-section__text">{{ __('To finish enabling two-factor authentication, scan the QR code or enter the setup key in your authenticator app.') }}</p>

                @error('setupData')
                    <x-comelo.notice type="error">{{ $message }}</x-comelo.notice>
                @enderror

                @if ($qrCodeSvg !== '')
                    <div class="comelo-qr" role="img" aria-label="{{ __('QR code for your authenticator app') }}">{!! $qrCodeSvg !!}</div>

                    <p class="comelo-settings-section__text">{{ __('or, enter the code manually') }}</p>
                    <p class="comelo-settings-section__key" data-test="manual-setup-key">{{ $manualSetupKey }}</p>
                @endif

                @if ($requiresConfirmation)
                    <form wire:submit="confirmTwoFactor" class="comelo-settings-section" novalidate>
                        <x-comelo.field
                            name="code"
                            :label="__('Authentication code')"
                            :hint="__('Enter the 6-digit code from your authenticator app.')"
                            wire:model="code"
                            :error="$errors->first('code')"
                            inputmode="numeric"
                            maxlength="6"
                            autocomplete="one-time-code"
                            required
                        />

                        <div class="comelo-settings-section__actions">
                            <x-comelo.button variant="primary" type="submit" data-test="confirm-two-factor-button">{{ __('Confirm') }}</x-comelo.button>
                            <x-comelo.button wire:click="cancelTwoFactorSetup">{{ __('Cancel') }}</x-comelo.button>
                        </div>
                    </form>
                @else
                    <div class="comelo-settings-section__actions">
                        <x-comelo.button variant="primary" wire:click="finishSetup">{{ __('Continue') }}</x-comelo.button>
                        <x-comelo.button wire:click="cancelTwoFactorSetup">{{ __('Cancel') }}</x-comelo.button>
                    </div>
                @endif
            @else
                <p class="comelo-settings-section__text">{{ __('When you enable two-factor authentication, you will be prompted for a secure pin during login. This pin can be retrieved from a TOTP-supported application on your phone.') }}</p>

                <div class="comelo-settings-section__actions">
                    <x-comelo.button variant="primary" wire:click="startTwoFactorSetup" data-test="enable-two-factor-button">{{ __('Enable 2FA') }}</x-comelo.button>
                </div>
            @endif
        </section>
    @endif
</main>
