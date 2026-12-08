@php
    $user = auth()->user();
@endphp

{{-- The dark wood bar of the panel: back to the pantry, the engraved title, the administrator and the way out. --}}
<header class="comelo-bar comelo-wood-dark admin-bar">
    <div class="comelo-bar__start">
        <a href="{{ route('home') }}" class="comelo-bar__brand comelo-settings__back comelo-focus">
            <span aria-hidden="true">←</span> {{ __('Pantry') }}
        </a>
    </div>
    <a href="{{ filament()->getUrl() }}" class="comelo-bar__title admin-bar__title comelo-focus">{{ __('Comelo · Administration') }}</a>
    <div class="comelo-bar__end">
        @if ($user)
            <span class="admin-bar__who">{{ $user->name }}</span>
            <form method="POST" action="{{ filament()->getLogoutUrl() }}" class="admin-bar__out">
                @csrf
                <button type="submit" class="admin-bar__button comelo-focus">{{ __('Log out') }}</button>
            </form>
        @endif
    </div>
</header>
