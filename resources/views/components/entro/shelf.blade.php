@props([
    'label' => null,
    'empty' => null,
])

<div {{ $attributes->class(['entro-shelf']) }} @if ($label) role="region" aria-label="{{ $label }}" @endif>
    @if ($slot->isEmpty())
        <div class="entro-shelf__empty">
            <p class="entro-postit">{{ $empty ?? __('Nothing to use up soon') }}</p>
        </div>
    @else
        <div class="entro-shelf__row">
            {{ $slot }}
        </div>
    @endif
    <div class="entro-shelf__plank" aria-hidden="true">
        <div class="entro-shelf__top entro-wood"></div>
        <div class="entro-shelf__front entro-wood"></div>
    </div>
</div>
