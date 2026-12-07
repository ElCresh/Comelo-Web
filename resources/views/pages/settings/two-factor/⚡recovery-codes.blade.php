<?php

use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public array $recoveryCodes = [];

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->loadRecoveryCodes();
    }

    /**
     * Generate new recovery codes for the user.
     */
    public function regenerateRecoveryCodes(GenerateNewRecoveryCodes $generateNewRecoveryCodes): void
    {
        $generateNewRecoveryCodes(auth()->user());

        $this->loadRecoveryCodes();
    }

    /**
     * Load the recovery codes for the user.
     */
    private function loadRecoveryCodes(): void
    {
        $user = auth()->user();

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

<div class="comelo-settings-section" x-data="{ showRecoveryCodes: false }">
    <h4 class="comelo-settings-section__title">{{ __('2FA recovery codes') }}</h4>
    <p class="comelo-settings-section__text">{{ __('Recovery codes let you regain access if you lose your 2FA device. Store them in a secure password manager.') }}</p>

    <div class="comelo-settings-section__actions">
        <x-comelo.button x-show="!showRecoveryCodes" x-on:click="showRecoveryCodes = true" aria-expanded="false" x-bind:aria-expanded="showRecoveryCodes.toString()" aria-controls="recovery-codes-section">{{ __('View recovery codes') }}</x-comelo.button>
        <x-comelo.button x-show="showRecoveryCodes" x-cloak x-on:click="showRecoveryCodes = false" aria-expanded="true" x-bind:aria-expanded="showRecoveryCodes.toString()" aria-controls="recovery-codes-section">{{ __('Hide recovery codes') }}</x-comelo.button>

        @if (filled($recoveryCodes))
            <x-comelo.button x-show="showRecoveryCodes" x-cloak wire:click="regenerateRecoveryCodes" data-test="regenerate-recovery-codes-button">{{ __('Regenerate codes') }}</x-comelo.button>
        @endif
    </div>

    <div id="recovery-codes-section" x-show="showRecoveryCodes" x-cloak class="comelo-settings-section">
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
