@php
    $labels = [
        'name' => __('Name'),
        'brand' => __('Brand'),
        'package_description' => __('Quantity'),
        'shape' => __('Shape'),
    ];
@endphp

<div class="space-y-4">
    @foreach ($labels as $field => $label)
        <div>
            <h4 class="font-semibold">{{ $label }}</h4>
            @forelse ($values[$field] ?? [] as $entry)
                <p>{{ $entry['value'] }} <span class="text-sm opacity-70">&times; {{ $entry['count'] }}</span></p>
            @empty
                <p class="opacity-70">&mdash;</p>
            @endforelse
        </div>
    @endforeach
</div>
