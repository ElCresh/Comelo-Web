{{-- The changes that Open Food Facts made to one cached product, newest first. --}}
@if ($changes->isEmpty())
    <p class="admin-muted">{{ __('No changes recorded yet.') }}</p>
@else
    <div class="admin-pad">
        <table class="admin-table">
            <caption class="admin-sr-only">{{ __('History') }}</caption>
            <thead>
                <tr>
                    <th scope="col">{{ __('Date') }}</th>
                    <th scope="col">{{ __('Field') }}</th>
                    <th scope="col">{{ __('Before') }}</th>
                    <th scope="col">{{ __('After') }}</th>
                    <th scope="col">{{ __('Source') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($changes as $change)
                    <tr>
                        <td>{{ $change->recorded_at->translatedFormat('j M, H:i') }}</td>
                        <td>{{ $fields[$change->field] ?? $change->field }}</td>
                        <td>@if (filled($change->old_value)){{ $change->field === 'shape' ? \App\Domain\PackagingShape::label($change->old_value) : $change->old_value }}@else<span class="admin-muted">— {{ __('empty') }}</span>@endif</td>
                        <td>@if (filled($change->new_value)){{ $change->field === 'shape' ? \App\Domain\PackagingShape::label($change->new_value) : $change->new_value }}@else<span class="admin-muted">— {{ __('empty') }}</span>@endif</td>
                        <td>{{ $sources[$change->source] ?? $change->source }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
