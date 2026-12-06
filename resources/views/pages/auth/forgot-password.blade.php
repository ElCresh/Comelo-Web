<x-layouts::door :title="__('Forgot password')">
    <main class="entro-door__main">
        <h1 class="entro-door__title">{{ __('Forgot password') }}</h1>
        <p class="entro-door__lead">{{ __('Enter your email to receive a password reset link') }}</p>

        @if (session('status'))
            <x-entro.notice type="info">{{ session('status') }}</x-entro.notice>
        @endif

        <form method="POST" action="{{ route('password.email') }}">
            @csrf

            <x-entro.field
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

            <x-entro.button variant="primary" type="submit" data-test="email-password-reset-link-button">{{ __('Email password reset link') }}</x-entro.button>
        </form>

        <p class="entro-door__links">
            <span>{{ __('Or, return to') }} <a class="entro-door__link entro-focus" href="{{ route('login') }}">{{ __('log in') }}</a></span>
        </p>
    </main>
</x-layouts::door>
