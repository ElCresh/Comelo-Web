<?php

use App\Concerns\RequiresRecentPasswordConfirmation;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    use RequiresRecentPasswordConfirmation;

    /**
     * Empty until the person asks to see the codes: they are sent only by an action, which checks
     * that the password confirmation is still recent.
     */
    #[Locked]
    public array $recoveryCodes = [];

    #[Locked]
    public bool $shown = false;

    /**
     * Show the recovery codes of the user.
     */
    public function showRecoveryCodes(): void
    {
        if ($this->passwordConfirmationExpired()) {
            return;
        }

        $this->loadRecoveryCodes();
        $this->shown = true;
    }

    /**
     * Hide the recovery codes: they leave the page.
     */
    public function hideRecoveryCodes(): void
    {
        $this->reset('recoveryCodes', 'shown');
    }

    /**
     * Generate new recovery codes for the user.
     */
    public function regenerateRecoveryCodes(GenerateNewRecoveryCodes $generateNewRecoveryCodes): void
    {
        if ($this->passwordConfirmationExpired()) {
            return;
        }

        $generateNewRecoveryCodes(auth()->user());

        $this->loadRecoveryCodes();
        $this->shown = true;
    }

    /**
     * Load the recovery codes for the user.
     */
    private function loadRecoveryCodes(): void
    {
        $user = auth()->user();
        $this->recoveryCodes = [];

        if ($user->hasEnabledTwoFactorAuthentication() && $user->two_factor_recovery_codes) {
            try {
                $this->recoveryCodes = json_decode(decrypt($user->two_factor_recovery_codes), true);
            } catch (Exception) {
                $this->addError('recoveryCodes', __('Failed to load recovery codes'));

                $this->recoveryCodes = [];
            }
        }
    }
}; ?>

<div class="comelo-settings-section">
    <h4 class="comelo-settings-section__title">{{ __('2FA recovery codes') }}</h4>
    <p class="comelo-settings-section__text">{{ __('Recovery codes let you regain access if you lose your 2FA device. Store them in a secure password manager.') }}</p>

    <div class="comelo-settings-section__actions">
        @if ($shown)
            <x-comelo.button wire:click="hideRecoveryCodes" aria-expanded="true" aria-controls="recovery-codes-section">{{ __('Hide recovery codes') }}</x-comelo.button>

            @if (filled($recoveryCodes))
                <x-comelo.button wire:click="regenerateRecoveryCodes" data-test="regenerate-recovery-codes-button">{{ __('Regenerate codes') }}</x-comelo.button>
            @endif
        @else
            <x-comelo.button wire:click="showRecoveryCodes" aria-expanded="false" aria-controls="recovery-codes-section">{{ __('View recovery codes') }}</x-comelo.button>
        @endif
    </div>

    <div id="recovery-codes-section" class="comelo-settings-section" @if (! $shown) hidden @endif>
        @error('recoveryCodes')
            <x-comelo.notice type="error">{{ $message }}</x-comelo.notice>
        @enderror

        @if (filled($recoveryCodes))
            <ul class="comelo-codes" aria-label="{{ __('Recovery codes') }}">
                @foreach ($recoveryCodes as $recoveryCode)
                    <li wire:key="recovery-code-{{ $loop->index }}">{{ $recoveryCode }}</li>
                @endforeach
            </ul>
            <p class="comelo-settings-section__text">{{ __('Each recovery code can be used once to access your account and will be removed after use. If you need more, click Regenerate codes above.') }}</p>
        @endif
    </div>
</div>
