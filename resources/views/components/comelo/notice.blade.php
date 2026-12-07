@props([
    'type' => 'info',
])

@php
    $type = in_array($type, ['info', 'warning', 'error'], true) ? $type : 'info';
    $prefix = ['info' => __('Note'), 'warning' => __('Warning'), 'error' => __('Error')][$type];
    $icon = [
        'info' => '<circle cx="10" cy="10" r="8" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M10 9v5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><circle cx="10" cy="6.2" r="1.1" fill="currentColor"/>',
        'warning' => '<path d="M10 2.5 18 17H2L10 2.5Z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M10 8v4.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><circle cx="10" cy="14.6" r="1.05" fill="currentColor"/>',
        'error' => '<circle cx="10" cy="10" r="8" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="m7 7 6 6M13 7l-6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>',
    ][$type];
@endphp

<div {{ $attributes->class(['comelo-notice', 'comelo-notice--'.$type]) }} role="{{ $type === 'info' ? 'status' : 'alert' }}">
    <svg class="comelo-notice__icon" viewBox="0 0 20 20" aria-hidden="true">{!! $icon !!}</svg>
    <div class="comelo-notice__text"><span class="comelo-sr-only">{{ $prefix }}: </span>{{ $slot }}</div>
</div>
