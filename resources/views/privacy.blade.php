<x-layouts::door :title="__('comelo.privacy.title')" :wide="true">
    <main class="comelo-door__main comelo-policy">
        <h1 class="comelo-door__title">{{ __('comelo.privacy.title') }}</h1>
        <p class="comelo-door__lead">{{ __('comelo.privacy.updated') }}</p>

        @foreach (__('comelo.privacy.intro') as $paragraph)
            <p>{{ $paragraph }}</p>
        @endforeach

        @foreach (__('comelo.privacy.sections') as $key => $section)
            <section class="comelo-policy__section" aria-labelledby="privacy-{{ $key }}">
                <h2 id="privacy-{{ $key }}" class="comelo-policy__heading">{{ $section['title'] }}</h2>
                @foreach ($section['body'] as $paragraph)
                    <p>{{ $paragraph }}</p>
                @endforeach
                @if ($key === 'rights')
                    <p><a class="comelo-door__link comelo-focus" href="{{ route('settings.account') }}">{{ __('comelo.privacy.delete_link') }}</a></p>
                @endif
            </section>
        @endforeach
    </main>
</x-layouts::door>
