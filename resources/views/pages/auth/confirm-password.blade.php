<x-layouts::door :title="__('Confirm password')">
    <main class="entro-door__main">
        <h1 class="entro-door__title">{{ __('Confirm password') }}</h1>
        <p class="entro-door__lead">{{ __('This is a secure area of the application. Please confirm your password before continuing.') }}</p>

        @if (session('status'))
            <x-entro.notice type="info">{{ session('status') }}</x-entro.notice>
        @endif

        <form method="POST" action="{{ route('password.confirm.store') }}">
            @csrf

            <x-entro.field
                name="password"
                :label="__('Password')"
                type="password"
                :error="$errors->first('password')"
                required
                autofocus
                autocomplete="current-password"
            />

            <x-entro.button variant="primary" type="submit" data-test="confirm-password-button">{{ __('Confirm') }}</x-entro.button>
        </form>
    </main>
</x-layouts::door>
