<x-layouts::door :title="__('Confirm password')">
    <main class="comelo-door__main">
        <h1 class="comelo-door__title">{{ __('Confirm password') }}</h1>
        <p class="comelo-door__lead">{{ __('This is a secure area of the application. Please confirm your password before continuing.') }}</p>

        @if (session('status'))
            <x-comelo.notice type="info">{{ session('status') }}</x-comelo.notice>
        @endif

        <form method="POST" action="{{ route('password.confirm.store') }}">
            @csrf

            <x-comelo.field
                name="password"
                :label="__('Password')"
                type="password"
                :error="$errors->first('password')"
                required
                autofocus
                autocomplete="current-password"
            />

            <x-comelo.button variant="primary" type="submit" data-test="confirm-password-button">{{ __('Confirm') }}</x-comelo.button>
        </form>
    </main>
</x-layouts::door>
