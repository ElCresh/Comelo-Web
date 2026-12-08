@php
    use App\Filament\Pages\Dashboard;

    $home = Dashboard::getUrl();
    $items = collect(filament()->getNavigation())
        ->flatMap(fn ($group) => $group->getItems())
        ->reject(fn ($item): bool => $item->getUrl() === $home);
@endphp

{{-- One binder tab per page; the open one is cut from the sheet's paper and joins it. --}}
{{-- On a phone the tabs scroll sideways: the open one is brought into view. --}}
<nav
    class="admin-tabs"
    aria-label="{{ __('Administration') }}"
    x-data
    x-init="$el.querySelector('[aria-current]')?.scrollIntoView({ block: 'nearest', inline: 'nearest' })"
>
    @foreach ($items as $item)
        @php
            $active = $item->isActive();
            $badge = $item->getBadge();
        @endphp
        <a
            href="{{ $item->getUrl() }}"
            @class(['admin-tab', 'comelo-focus', 'is-active' => $active])
            @if ($active) aria-current="page" @endif
        >
            <span>{{ $item->getLabel() }}</span>
            @if (filled($badge))
                <span class="admin-tab__count" @if (filled($tooltip = $item->getBadgeTooltip())) title="{{ $tooltip }}" @endif>{{ $badge }}</span>
            @endif
        </a>
    @endforeach
</nav>
