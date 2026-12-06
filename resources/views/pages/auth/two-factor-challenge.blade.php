<x-layouts::door :title="__('Two-factor authentication')">
    <main
        class="entro-door__main"
        x-data="{
            showRecoveryInput: @js($errors->has('recovery_code')),
            toggleInput() {
                this.showRecoveryInput = !this.showRecoveryInput;
                this.$refs.code.value = '';
                this.$refs.recovery.value = '';

                this.$nextTick(() => (this.showRecoveryInput ? this.$refs.recovery : this.$refs.code).focus());
            },
        }"
    >
        <div x-show="!showRecoveryInput">
            <h1 class="entro-door__title">{{ __('Authentication code') }}</h1>
            <p class="entro-door__lead">{{ __('Enter the authentication code provided by your authenticator application.') }}</p>
        </div>

        <div x-show="showRecoveryInput" x-cloak>
            <h1 class="entro-door__title">{{ __('Recovery code') }}</h1>
            <p class="entro-door__lead">{{ __('Please confirm access to your account by entering one of your emergency recovery codes.') }}</p>
        </div>

        <form method="POST" action="{{ route('two-factor.login.store') }}">
            @csrf

            <div x-show="!showRecoveryInput">
                <x-entro.field
                    name="code"
                    :label="__('Authentication code')"
                    :error="$errors->first('code')"
                    x-ref="code"
                    x-bind:disabled="showRecoveryInput"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    maxlength="6"
                    autofocus
                />
            </div>

            <div x-show="showRecoveryInput" x-cloak>
                <x-entro.field
                    name="recovery_code"
                    :label="__('Recovery code')"
                    :error="$errors->first('recovery_code')"
                    x-ref="recovery"
                    x-bind:disabled="!showRecoveryInput"
                    autocomplete="one-time-code"
                />
            </div>

            <x-entro.button variant="primary" type="submit">{{ __('Continue') }}</x-entro.button>
        </form>

        <p class="entro-door__links">
            <span>{{ __('or you can') }}
                <button type="button" class="entro-door__link entro-focus" x-on:click="toggleInput()" x-show="!showRecoveryInput">{{ __('login using a recovery code') }}</button>
                <button type="button" class="entro-door__link entro-focus" x-on:click="toggleInput()" x-show="showRecoveryInput" x-cloak>{{ __('login using an authentication code') }}</button>
            </span>
        </p>
    </main>
</x-layouts::door>
