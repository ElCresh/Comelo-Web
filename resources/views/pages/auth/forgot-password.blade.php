<x-layouts::door :title="__('Forgot password')">
    <main class="comelo-door__main">
        <h1 class="comelo-door__title">{{ __('Forgot password') }}</h1>
        <p class="comelo-door__lead">{{ __('Enter your email to receive a password reset link') }}</p>

        @if (session('status'))
            <x-comelo.notice type="info">{{ session('status') }}</x-comelo.notice>
        @endif

        <form method="POST" action="{{ route('password.email') }}">
            @csrf

            <x-comelo.field
                name="email"
                :label="__('Email address')"
                type="email"
                :value="old('email')"
                :error="$errors->first('email')"
                required
                autofocus
                autocomplete="email"
                placeholder="email@example.com"
            />

            <x-comelo.button variant="primary" type="submit" data-test="email-password-reset-link-button">{{ __('Email password reset link') }}</x-comelo.button>
        </form>

        <p class="comelo-door__links">
            <span>{{ __('Or, return to') }} <a class="comelo-door__link comelo-focus" href="{{ route('login') }}">{{ __('log in') }}</a></span>
        </p>
    </main>
</x-layouts::door>
