<x-layouts::door :title="__('Invitation')">
    @push('head')
        <meta name="referrer" content="no-referrer">
    @endpush

    <main class="entro-door__main">
        <h1 class="entro-door__title">{{ __('Invitation') }}</h1>

        @if ($state === 'open' || $state === 'guest')
            <p class="entro-door__lead">{{ $inviter ? __(':inviter invited you to join :household.', ['inviter' => $inviter, 'household' => $household]) : __('You are invited to join :household.', ['household' => $household]) }}</p>

            @if ($state === 'open')
                <form method="POST" action="{{ route('invite.accept', ['token' => $token]) }}">
                    @csrf
                    <x-entro.button variant="primary" type="submit">{{ __('Join the household') }}</x-entro.button>
                </form>
            @else
                <x-entro.button variant="primary" :href="route('login')">{{ __('Log in') }}</x-entro.button>
                {{-- A usable invitation always opens the registration, even when it is closed for everyone else. --}}
                <x-entro.button :href="route('register')">{{ __('Create an account') }}</x-entro.button>
            @endif
        @elseif ($state === 'member')
            <p class="entro-door__lead">{{ __('You are already a member of :household.', ['household' => $household]) }}</p>
            <x-entro.button variant="primary" :href="route('home')">{{ __('Open the pantry') }}</x-entro.button>
        @elseif ($state === 'invalid')
            <x-entro.notice type="warning">{{ __('This invitation is no longer valid.') }}</x-entro.notice>
            <x-entro.button :href="route('login')">{{ __('Log in') }}</x-entro.button>
        @else
            <x-entro.notice type="warning">{{ __('This invitation does not exist.') }}</x-entro.notice>
            <x-entro.button :href="route('login')">{{ __('Log in') }}</x-entro.button>
        @endif
    </main>
</x-layouts::door>
