@php
    // Chosen on the server, so it works without scripts: ?recovery=1, or after a refused recovery code.
    $recovery = request()->boolean('recovery') || $errors->has('recovery_code');
@endphp

<x-layouts::door :title="__('Two-factor authentication')">
    <main class="entro-door__main">
        @if ($recovery)
            <h1 class="entro-door__title">{{ __('Recovery code') }}</h1>
            <p class="entro-door__lead">{{ __('Please confirm access to your account by entering one of your emergency recovery codes.') }}</p>
        @else
            <h1 class="entro-door__title">{{ __('Authentication code') }}</h1>
            <p class="entro-door__lead">{{ __('Enter the authentication code provided by your authenticator application.') }}</p>
        @endif

        <form method="POST" action="{{ route('two-factor.login.store') }}">
            @csrf

            @if ($recovery)
                <x-entro.field
                    name="recovery_code"
                    :label="__('Recovery code')"
                    :error="$errors->first('recovery_code')"
                    required
                    autofocus
                    autocomplete="one-time-code"
                />
            @else
                <x-entro.field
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

            <x-entro.button variant="primary" type="submit">{{ __('Continue') }}</x-entro.button>
        </form>

        <p class="entro-door__links">
            <span>{{ __('or you can') }}
                @if ($recovery)
                    <a class="entro-door__link entro-focus" href="{{ route('two-factor.login') }}">{{ __('login using an authentication code') }}</a>
                @else
                    <a class="entro-door__link entro-focus" href="{{ route('two-factor.login', ['recovery' => 1]) }}">{{ __('login using a recovery code') }}</a>
                @endif
            </span>
        </p>
    </main>
</x-layouts::door>
