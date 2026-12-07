@php
    // Chosen on the server, so it works without scripts: ?recovery=1, or after a refused recovery code.
    $recovery = request()->boolean('recovery') || $errors->has('recovery_code');
@endphp

<x-layouts::door :title="__('Two-factor authentication')">
    <main class="comelo-door__main">
        @if ($recovery)
            <h1 class="comelo-door__title">{{ __('Recovery code') }}</h1>
            <p class="comelo-door__lead">{{ __('Please confirm access to your account by entering one of your emergency recovery codes.') }}</p>
        @else
            <h1 class="comelo-door__title">{{ __('Authentication code') }}</h1>
            <p class="comelo-door__lead">{{ __('Enter the authentication code provided by your authenticator application.') }}</p>
        @endif

        <form method="POST" action="{{ route('two-factor.login.store') }}">
            @csrf

            @if ($recovery)
                <x-comelo.field
                    name="recovery_code"
                    :label="__('Recovery code')"
                    :error="$errors->first('recovery_code')"
                    required
                    autofocus
                    autocomplete="one-time-code"
                />
            @else
                <x-comelo.field
                    name="code"
                    :label="__('Authentication code')"
                    :error="$errors->first('code')"
                    required
                    autofocus
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    maxlength="6"
                />
            @endif

            <x-comelo.button variant="primary" type="submit">{{ __('Continue') }}</x-comelo.button>
        </form>

        <p class="comelo-door__links">
            <span>{{ __('or you can') }}
                @if ($recovery)
                    <a class="comelo-door__link comelo-focus" href="{{ route('two-factor.login') }}">{{ __('login using an authentication code') }}</a>
                @else
                    <a class="comelo-door__link comelo-focus" href="{{ route('two-factor.login', ['recovery' => 1]) }}">{{ __('login using a recovery code') }}</a>
                @endif
            </span>
        </p>
    </main>
</x-layouts::door>
