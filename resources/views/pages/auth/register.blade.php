<x-layouts::door :title="__('Register')">
    <main class="comelo-door__main">
        <h1 class="comelo-door__title">{{ __('Create an account') }}</h1>
        <p class="comelo-door__lead">{{ __('Enter your details below to create your account') }}</p>

        @if (session('status'))
            <x-comelo.notice type="info">{{ session('status') }}</x-comelo.notice>
        @endif

        @if ($errors->has('invitation_token'))
            <x-comelo.notice type="error">{{ $errors->first('invitation_token') }}</x-comelo.notice>
        @endif

        <form method="POST" action="{{ route('register.store') }}">
            @csrf

            {{-- The browser's time zone, proposed as the account's; the server keeps UTC when it is missing or unknown. --}}
            <input type="hidden" name="timezone" value="{{ old('timezone') }}" data-timezone>

            <x-comelo.field
                name="name"
                :label="__('Name')"
                :value="old('name')"
                :error="$errors->first('name')"
                required
                autofocus
                autocomplete="name"
            />

            <x-comelo.field
                name="email"
                :label="__('Email address')"
                type="email"
                :value="old('email')"
                :error="$errors->first('email')"
                required
                autocomplete="email"
                placeholder="email@example.com"
            />

            <x-comelo.field
                name="password"
                :label="__('Password')"
                type="password"
                :error="$errors->first('password')"
                required
                autocomplete="new-password"
            />

            <x-comelo.field
                name="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
            />

            <x-comelo.button variant="primary" type="submit" data-test="register-user-button">{{ __('Create account') }}</x-comelo.button>
        </form>

        <p class="comelo-door__links">
            <span>{{ __('Already have an account?') }} <a class="comelo-door__link comelo-focus" href="{{ route('login') }}">{{ __('Log in') }}</a></span>
        </p>
    </main>

    <script>
        (function () {
            var field = document.querySelector('[data-timezone]');

            if (field && !field.value) {
                try {
                    field.value = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
                } catch (e) {
                    field.value = '';
                }
            }
        })();
    </script>
</x-layouts::door>
