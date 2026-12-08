{{-- The latest daily files of Open Food Facts that were read, with what each one did. --}}
<div class="admin-pad">
    <table class="admin-table">
        <caption class="admin-sr-only">{{ __('Latest imports') }}</caption>
        <thead>
            <tr>
                <th scope="col">{{ __('File') }}</th>
                <th scope="col">{{ __('Imported') }}</th>
                <th scope="col">{{ __('Read') }}</th>
                <th scope="col">{{ __('Updated') }}</th>
                <th scope="col">{{ __('Found') }}</th>
                <th scope="col">{{ __('Households queued') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($imports as $import)
                <tr>
                    <td>{{ $import->file }}</td>
                    <td>{{ $import->imported_at->translatedFormat('j M, H:i') }}</td>
                    <td>{{ number_format($import->products_read) }}</td>
                    <td>{{ number_format($import->products_updated) }}</td>
                    <td>{{ number_format($import->products_found) }}</td>
                    <td>{{ number_format($import->households_queued) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="admin-muted">{{ __('No daily file has been read yet.') }}</td></tr>
            @endforelse
        </tbody>
    </table>
    <div class="admin-pad__rest" aria-hidden="true"></div>
</div>
