@props([
    'name',
    'quantity' => null,
    'expiryLabel' => null,
    'urgency' => null,
    'href' => null,
    'editHref' => null,
    'action' => null,
    'editAction' => null,
])

@php
    $level = App\Support\Urgency::fromValue($urgency);
    $due = $level->describe($expiryLabel);
    $tag = $href ? 'a' : ($action ? 'button' : 'div');
@endphp

<div {{ $attributes->class(['entro-pad-row']) }} data-urgency="{{ $level->value }}">
    <{{ $tag }}
        @if ($href) href="{{ $href }}" @elseif ($action) type="button" wire:click="{{ $action }}" @endif
        class="entro-pad-row__main {{ $tag !== 'div' ? 'entro-focus' : '' }}"
    >
        <span class="entro-pad-row__name">{{ $name }}</span>
        <span class="entro-pad-row__quantity">{{ $quantity }}</span>
        <span class="entro-pad-row__due">{{ $due }}</span>
    </{{ $tag }}>
    @if ($editAction)
        <button type="button" wire:click="{{ $editAction }}" class="entro-pad-row__edit entro-focus" aria-label="{{ __('Edit :name', ['name' => $name]) }}" title="{{ __('Edit') }}">
            <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M3.5 13.8 3 17l3.2-.5L16 6.7 13.3 4 3.5 13.8Z M12.2 5.1l2.7 2.7" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
        </button>
    @elseif ($editHref)
        <a href="{{ $editHref }}" class="entro-pad-row__edit entro-focus" aria-label="{{ __('Edit :name', ['name' => $name]) }}" title="{{ __('Edit') }}">
            <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M3.5 13.8 3 17l3.2-.5L16 6.7 13.3 4 3.5 13.8Z M12.2 5.1l2.7 2.7" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
        </a>
    @endif
</div>
