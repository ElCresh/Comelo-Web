@props([
    'items' => [],
    'active' => null,
    'label' => null,
    'wideCurrent' => null,
])

{{-- wideCurrent: the item whose sheet sits beside the menu on a wide screen (the settings index); it is marked current only there. --}}
<nav
    {{ $attributes->class(['comelo-settings-menu']) }}
    aria-label="{{ $label ?? __('Settings') }}"
    @if ($wideCurrent !== null) x-data="{ wide: false }" x-init="const query = matchMedia('(min-width: 48rem)'); wide = query.matches; query.addEventListener('change', (event) => wide = event.matches)" @endif
>
    <ul class="comelo-settings-menu__list">
        @foreach ($items as [$key, $text, $href])
            <li>
                <a
                    href="{{ $href }}"
                    @class(['comelo-settings-menu__item', 'comelo-focus', 'is-active' => $key === $active])
                    @if ($key === $active) aria-current="page" @endif
                    @if ($key === $wideCurrent && $key !== $active) data-wide-current x-bind:aria-current="wide ? 'page' : null" x-bind:class="{ 'is-active': wide }" @endif
                >{{ $text }}</a>
            </li>
        @endforeach
    </ul>
</nav>
