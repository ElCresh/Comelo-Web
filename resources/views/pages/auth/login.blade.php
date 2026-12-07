<x-layouts::door :title="__('Log in')">
    <main class="comelo-door__main">
        <h1 class="comelo-door__title">{{ __('Log in to your account') }}</h1>
        <p class="comelo-door__lead">{{ __('Enter your email and password below to log in') }}</p>

        @if (session('status'))
            <x-comelo.notice type="info">{{ session('status') }}</x-comelo.notice>
        @endif

        <form method="POST" action="{{ route('login.store') }}">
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

            <x-comelo.field
                name="password"
                :label="__('Password')"
                type="password"
                :error="$errors->first('password')"
                required
                autocomplete="current-password"
            />

            <label class="comelo-check">
                <input type="checkbox" name="remember" value="1" class="comelo-check__box comelo-focus" @checked(old('remember'))>
                <span>{{ __('Remember me') }}</span>
            </label>

            <x-comelo.button variant="primary" type="submit" data-test="login-button">{{ __('Log in') }}</x-comelo.button>
        </form>

        <p class="comelo-door__links">
            @if (Route::has('password.request'))
                <a class="comelo-door__link comelo-focus" href="{{ route('password.request') }}">{{ __('Forgot your password?') }}</a>
            @endif
            @if (($canRegister ?? false) && Route::has('register'))
                <span>{{ __('Don\'t have an account?') }} <a class="comelo-door__link comelo-focus" href="{{ route('register') }}">{{ __('Sign up') }}</a></span>
            @endif
        </p>
    </main>
</x-layouts::door>
