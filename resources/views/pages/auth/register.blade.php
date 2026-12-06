<x-layouts::door :title="__('Register')">
    <main class="entro-door__main">
        <h1 class="entro-door__title">{{ __('Create an account') }}</h1>
        <p class="entro-door__lead">{{ __('Enter your details below to create your account') }}</p>

        @if (session('status'))
            <x-entro.notice type="info">{{ session('status') }}</x-entro.notice>
        @endif

        @if ($errors->has('invitation_token'))
            <x-entro.notice type="error">{{ $errors->first('invitation_token') }}</x-entro.notice>
        @endif

        <form method="POST" action="{{ route('register.store') }}">
            @csrf

            {{-- The browser's time zone, proposed as the account's; the server keeps UTC when it is missing or unknown. --}}
            <input type="hidden" name="timezone" value="{{ old('timezone') }}" data-timezone>

            <x-entro.field
                name="name"
                :label="__('Name')"
                :value="old('name')"
                :error="$errors->first('name')"
                required
                autofocus
                autocomplete="name"
            />

            <x-entro.field
                name="email"
                :label="__('Email address')"
                type="email"
                :value="old('email')"
                :error="$errors->first('email')"
                required
                autocomplete="email"
                placeholder="email@example.com"
            />

            <x-entro.field
                name="password"
                :label="__('Password')"
                type="password"
                :error="$errors->first('password')"
                required
                autocomplete="new-password"
            />

            <x-entro.field
                name="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
            />

            <x-entro.button variant="primary" type="submit" data-test="register-user-button">{{ __('Create account') }}</x-entro.button>
        </form>

        <p class="entro-door__links">
            <span>{{ __('Already have an account?') }} <a class="entro-door__link entro-focus" href="{{ route('login') }}">{{ __('Log in') }}</a></span>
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
