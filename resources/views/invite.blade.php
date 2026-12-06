<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>{{ __('Invitation') }}</title>
</head>
<body>
    <h1>{{ __('Invitation') }}</h1>

    @if ($state === 'open' || $state === 'guest')
        <p>{{ $inviter ? __(':inviter invited you to join :household.', ['inviter' => $inviter, 'household' => $household]) : __('You are invited to join :household.', ['household' => $household]) }}</p>
        @if ($state === 'open')
            <form method="POST" action="{{ route('invite.accept', ['token' => $token]) }}">
                @csrf
                <button type="submit">{{ __('Join the household') }}</button>
            </form>
        @else
            <p><a href="{{ route('login') }}">{{ __('Log in') }}</a> | <a href="{{ route('register') }}">{{ __('Sign up') }}</a></p>
        @endif
    @elseif ($state === 'member')
        <p>{{ __('You are already a member of :household.', ['household' => $household]) }}</p>
        <p><a href="{{ route('dashboard') }}">{{ __('Dashboard') }}</a></p>
    @elseif ($state === 'invalid')
        <p>{{ __('This invitation is no longer valid.') }}</p>
    @else
        <p>{{ __('This invitation does not exist.') }}</p>
    @endif
</body>
</html>
