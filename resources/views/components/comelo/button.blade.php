@props([
    'variant' => 'plain',
    'href' => null,
    'type' => 'button',
])

@php
    $variant = in_array($variant, ['primary', 'danger'], true) ? $variant : 'plain';
    $classes = ['comelo-button', 'comelo-focus', 'comelo-button--'.$variant, 'comelo-wood-dark' => $variant === 'primary'];
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
