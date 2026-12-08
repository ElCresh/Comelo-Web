@php
    $appearance = auth()->user()?->appearance ?? 'system';
@endphp
{{-- Before the CSS. The class for "dark" is printed on <html> (partials.appearance-class); "system" and guests follow the device. --}}
@if ($appearance === 'system')
    <script>
        if (window.matchMedia('(prefers-color-scheme: dark)').matches) {
            document.documentElement.classList.add('dark');
        }
    </script>
@endif
<script>
    (function () {
        var root = document.documentElement;
        var media = window.matchMedia('(prefers-color-scheme:dark)');
        var current = @js($appearance);

        function apply() {
            root.classList.toggle('dark', current === 'dark' || (current === 'system' && media.matches));
        }

        // Applies an appearance on the page at once: 'system', 'light' or 'dark'.
        window.comeloSetAppearance = function (value) {
            current = value === 'dark' || value === 'light' ? value : 'system';
            apply();
        };

        // While the appearance is 'system', follow the device.
        media.addEventListener('change', apply);

        // wire:navigate copies the attributes of the new html element, which carries no "dark" class for 'system'.
        document.addEventListener('livewire:navigated', apply);
    })();
</script>
