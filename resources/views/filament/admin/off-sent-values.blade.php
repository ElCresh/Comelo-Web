{{-- What was sent to Open Food Facts for one code, who confirmed it and when. --}}
@php
    $labels = [
        'name' => __('Name'),
        'lang' => __('Name language'),
        'brand' => __('Brand'),
        'quantity' => __('Quantity'),
    ];
@endphp

<div class="space-y-4">
    @foreach ($labels as $field => $label)
        <div>
            <h4 class="font-semibold">{{ $label }}</h4>
            @if (filled($values[$field] ?? null))
                <p>{{ $field === 'lang' ? ($languages[$values[$field]] ?? $values[$field]) : $values[$field] }}</p>
            @else
                <p class="opacity-70">&mdash;</p>
            @endif
        </div>
    @endforeach
    <div>
        <h4 class="font-semibold">{{ __('Sent by') }}</h4>
        <p>{{ $by ?? '—' }}@if ($at) <span class="text-sm opacity-70">{{ $at->translatedFormat('j M Y, H:i') }}</span>@endif</p>
    </div>
</div>
