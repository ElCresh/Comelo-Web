<x-layouts::door :title="__('Email verification')">
    <main class="entro-door__main">
        <h1 class="entro-door__title">{{ __('Email verification') }}</h1>
        <p class="entro-door__lead">{{ __('Please verify your email address by clicking on the link we just emailed to you.') }}</p>

        @if (session('status') == 'verification-link-sent')
            <x-entro.notice type="info">{{ __('A new verification link has been sent to the email address you provided during registration.') }}</x-entro.notice>
        @endif

        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <x-entro.button variant="primary" type="submit">{{ __('Resend verification email') }}</x-entro.button>
        </form>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <x-entro.button type="submit" data-test="logout-button">{{ __('Log out') }}</x-entro.button>
        </form>
    </main>
</x-layouts::door>
