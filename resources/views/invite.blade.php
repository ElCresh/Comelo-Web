<x-layouts::door :title="__('Invitation')">
    @push('head')
        <meta name="referrer" content="no-referrer">
    @endpush

    <main class="comelo-door__main">
        <h1 class="comelo-door__title">{{ __('Invitation') }}</h1>

        @if ($state === 'open' || $state === 'guest')
            <p class="comelo-door__lead">{{ $inviter ? __(':inviter invited you to join :household.', ['inviter' => $inviter, 'household' => $household]) : __('You are invited to join :household.', ['household' => $household]) }}</p>

            @if ($state === 'open')
                <form method="POST" action="{{ route('invite.accept', ['token' => $token]) }}">
                    @csrf
                    <x-comelo.button variant="primary" type="submit">{{ __('Join the household') }}</x-comelo.button>
                </form>
            @else
                <x-comelo.button variant="primary" :href="route('login')">{{ __('Log in') }}</x-comelo.button>
                {{-- A usable invitation always opens the registration, even when it is closed for everyone else. --}}
                <x-comelo.button :href="route('register')">{{ __('Create an account') }}</x-comelo.button>
            @endif
        @elseif ($state === 'member')
            <p class="comelo-door__lead">{{ __('You are already a member of :household.', ['household' => $household]) }}</p>
            <x-comelo.button variant="primary" :href="route('home')">{{ __('Open the pantry') }}</x-comelo.button>
        @elseif ($state === 'invalid')
            <x-comelo.notice type="warning">{{ __('This invitation is no longer valid.') }}</x-comelo.notice>
            <x-comelo.button :href="route('login')">{{ __('Log in') }}</x-comelo.button>
        @else
            <x-comelo.notice type="warning">{{ __('This invitation does not exist.') }}</x-comelo.notice>
            <x-comelo.button :href="route('login')">{{ __('Log in') }}</x-comelo.button>
        @endif
    </main>
</x-layouts::door>
