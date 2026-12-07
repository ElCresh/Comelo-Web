<x-layouts::door :title="__('Email verification')">
    <main class="comelo-door__main">
        <h1 class="comelo-door__title">{{ __('Email verification') }}</h1>
        <p class="comelo-door__lead">{{ __('Please verify your email address by clicking on the link we just emailed to you.') }}</p>

        @if (session('status') == 'verification-link-sent')
            <x-comelo.notice type="info">{{ __('A new verification link has been sent to the email address you provided during registration.') }}</x-comelo.notice>
        @endif

        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <x-comelo.button variant="primary" type="submit">{{ __('Resend verification email') }}</x-comelo.button>
        </form>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <x-comelo.button type="submit" data-test="logout-button">{{ __('Log out') }}</x-comelo.button>
        </form>
    </main>
</x-layouts::door>
