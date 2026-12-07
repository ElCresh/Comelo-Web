<x-layouts::door :title="__('Reset password')">
    <main class="comelo-door__main">
        <h1 class="comelo-door__title">{{ __('Reset password') }}</h1>
        <p class="comelo-door__lead">{{ __('Please enter your new password below') }}</p>

        @if (session('status'))
            <x-comelo.notice type="info">{{ session('status') }}</x-comelo.notice>
        @endif

        @if ($errors->has('token'))
            <x-comelo.notice type="error">{{ $errors->first('token') }}</x-comelo.notice>
        @endif

        <form method="POST" action="{{ route('password.update') }}">
            @csrf
            <input type="hidden" name="token" value="{{ request()->route('token') }}">

            <x-comelo.field
                name="email"
                :label="__('Email')"
                type="email"
                :value="old('email', request('email'))"
                :error="$errors->first('email')"
                required
                autocomplete="email"
            />

            <x-comelo.field
                name="password"
                :label="__('Password')"
                type="password"
                :error="$errors->first('password')"
                required
                autofocus
                autocomplete="new-password"
            />

            <x-comelo.field
                name="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
            />

            <x-comelo.button variant="primary" type="submit" data-test="reset-password-button">{{ __('Reset password') }}</x-comelo.button>
        </form>
    </main>
</x-layouts::door>
