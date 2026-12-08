@if (config('comelo.beta'))
    <span {{ $attributes->class(['comelo-beta']) }} data-test="beta-badge" title="{{ __('This version is still being tested') }}"><span aria-hidden="true">{{ __('Beta') }}</span><span class="comelo-sr-only">{{ __('Beta') }}: {{ __('This version is still being tested') }}</span></span>
@endif
