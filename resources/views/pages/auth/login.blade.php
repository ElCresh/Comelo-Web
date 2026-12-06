<x-layouts::door :title="__('Log in')">
    <main class="entro-door__main">
        <h1 class="entro-door__title">{{ __('Log in to your account') }}</h1>
        <p class="entro-door__lead">{{ __('Enter your email and password below to log in') }}</p>

        @if (session('status'))
            <x-entro.notice type="info">{{ session('status') }}</x-entro.notice>
        @endif

        <form method="POST" action="{{ route('login.store') }}">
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

            <x-entro.field
                name="password"
                :label="__('Password')"
                type="password"
                :error="$errors->first('password')"
                required
                autocomplete="current-password"
            />

            <label class="entro-check">
                <input type="checkbox" name="remember" value="1" class="entro-check__box entro-focus" @checked(old('remember'))>
                <span>{{ __('Remember me') }}</span>
            </label>

            <x-entro.button variant="primary" type="submit" data-test="login-button">{{ __('Log in') }}</x-entro.button>
        </form>

        <p class="entro-door__links">
            @if (Route::has('password.request'))
                <a class="entro-door__link entro-focus" href="{{ route('password.request') }}">{{ __('Forgot your password?') }}</a>
            @endif
            @if (($canRegister ?? false) && Route::has('register'))
                <span>{{ __('Don\'t have an account?') }} <a class="entro-door__link entro-focus" href="{{ route('register') }}">{{ __('Sign up') }}</a></span>
            @endif
        </p>
    </main>
</x-layouts::door>
