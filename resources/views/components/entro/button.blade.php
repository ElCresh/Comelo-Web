@props([
    'variant' => 'plain',
    'href' => null,
    'type' => 'button',
])

@php
    $variant = $variant === 'primary' ? 'primary' : 'plain';
    $classes = ['entro-button', 'entro-focus', 'entro-button--'.$variant, 'entro-wood-dark' => $variant === 'primary'];
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
