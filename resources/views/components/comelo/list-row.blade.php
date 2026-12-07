@props([
    'title',
    'subtitle' => null,
])

<div {{ $attributes->class(['comelo-list-row']) }}>
    <div class="comelo-list-row__text">
        <p class="comelo-list-row__title">{{ $title }}</p>
        @if ($subtitle)
            <p class="comelo-list-row__subtitle">{{ $subtitle }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="comelo-list-row__actions">{{ $actions }}</div>
    @endisset
</div>
