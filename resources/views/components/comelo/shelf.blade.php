@props([
    'label' => null,
    'empty' => null,
])

<div {{ $attributes->class(['comelo-shelf']) }} @if ($label) role="region" aria-label="{{ $label }}" @endif>
    @if ($slot->isEmpty())
        <div class="comelo-shelf__empty">
            <p class="comelo-postit">{{ $empty ?? __('Nothing to use up soon') }}</p>
        </div>
    @else
        <div class="comelo-shelf__row">
            {{ $slot }}
        </div>
    @endif
    <div class="comelo-shelf__plank" aria-hidden="true">
        <div class="comelo-shelf__top comelo-wood"></div>
        <div class="comelo-shelf__front comelo-wood"></div>
    </div>
</div>
