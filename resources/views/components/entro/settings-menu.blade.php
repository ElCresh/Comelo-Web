@props([
    'items' => [],
    'active' => null,
    'label' => null,
])

<nav {{ $attributes->class(['entro-settings-menu']) }} aria-label="{{ $label ?? __('Settings') }}">
    <ul class="entro-settings-menu__list">
        @foreach ($items as [$key, $text, $href])
            <li>
                <a
                    href="{{ $href }}"
                    @class(['entro-settings-menu__item', 'entro-focus', 'is-active' => $key === $active])
                    @if ($key === $active) aria-current="page" @endif
                >{{ $text }}</a>
            </li>
        @endforeach
    </ul>
</nav>
