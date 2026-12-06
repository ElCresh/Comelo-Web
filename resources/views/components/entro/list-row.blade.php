@props([
    'title',
    'subtitle' => null,
])

<div {{ $attributes->class(['entro-list-row']) }}>
    <div class="entro-list-row__text">
        <p class="entro-list-row__title">{{ $title }}</p>
        @if ($subtitle)
            <p class="entro-list-row__subtitle">{{ $subtitle }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="entro-list-row__actions">{{ $actions }}</div>
    @endisset
</div>
