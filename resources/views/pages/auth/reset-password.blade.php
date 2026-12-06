<x-layouts::door :title="__('Reset password')">
    <main class="entro-door__main">
        <h1 class="entro-door__title">{{ __('Reset password') }}</h1>
        <p class="entro-door__lead">{{ __('Please enter your new password below') }}</p>

        @if (session('status'))
            <x-entro.notice type="info">{{ session('status') }}</x-entro.notice>
        @endif

        @if ($errors->has('token'))
            <x-entro.notice type="error">{{ $errors->first('token') }}</x-entro.notice>
        @endif

        <form method="POST" action="{{ route('password.update') }}">
            @csrf
            <input type="hidden" name="token" value="{{ request()->route('token') }}">

            <x-entro.field
                name="email"
                :label="__('Email')"
                type="email"
                :value="old('email', request('email'))"
                :error="$errors->first('email')"
                required
                autocomplete="email"
            />

            <x-entro.field
                name="password"
                :label="__('Password')"
                type="password"
                :error="$errors->first('password')"
                required
                autofocus
                autocomplete="new-password"
            />

            <x-entro.field
                name="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
            />

            <x-entro.button variant="primary" type="submit" data-test="reset-password-button">{{ __('Reset password') }}</x-entro.button>
        </form>
    </main>
</x-layouts::door>
