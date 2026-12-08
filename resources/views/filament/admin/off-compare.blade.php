{{-- The correctable fields of a cached product on a ruled pad: the Open Food Facts value, struck
     through when corrected, and the handwritten correction. --}}
<div class="admin-pad">
    <table class="admin-table admin-compare">
        <caption class="admin-sr-only">{{ __('Correctable fields: OFF value and correction') }}</caption>
        <thead>
            <tr>
                <th scope="col" class="admin-select"><span class="admin-sr-only">{{ __('Mark') }}</span></th>
                <th scope="col" class="admin-narrow-title">{{ __('OFF value') }} · {{ __('Correction') }}</th>
                <th scope="col">{{ __('Field') }}</th>
                <th scope="col">{{ __('OFF value') }}</th>
                <th scope="col">{{ __('Correction') }}</th>
                <th scope="col"><span class="admin-sr-only">{{ __('Actions') }}</span></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $line)
                <tr @class(['is-corrected' => $line['corrected'], 'is-changed' => $line['changed']])>
                    <td class="admin-select">
                        @if ($line['changed'])
                            <span class="admin-mark admin-mark--changed" title="{{ __('OFF changed') }}" aria-label="{{ __('OFF changed') }}">!</span>
                        @elseif ($line['corrected'])
                            <span class="admin-mark" title="{{ __('Corrected') }}" aria-label="{{ __('Corrected') }}">✎</span>
                        @endif
                    </td>
                    <td data-col="field">{{ $line['label'] }}</td>
                    <td data-col="off">
                        @if (filled($line['off']))
                            <span @class(['admin-strike' => $line['corrected']])>{{ $line['off'] }}</span>
                        @else
                            <span class="admin-muted">— {{ __('empty') }}</span>
                        @endif
                        @if ($line['changed'])
                            <span class="admin-was">{{ __('OFF had “:value” when corrected', ['value' => $line['offWhenCorrected'] ?? '—']) }}</span>
                        @endif
                    </td>
                    <td data-col="correction" @class(['admin-muted' => ! $line['corrected']])>
                        @if (! $line['corrected'])
                            — {{ __('uses OFF') }}
                        @elseif (filled($line['correction']))
                            {{ $line['correction'] }}
                        @else
                            {{ __('Kept empty') }}
                        @endif
                    </td>
                    <td data-col="actions">
                        <span class="admin-row-actions">
                            <button type="button" class="admin-mini" wire:click="mountAction('correct', @js(['field' => $line['field']]))">{{ __('Correct') }}</button>
                            @if ($line['corrected'])
                                <button type="button" class="admin-mini" wire:click="mountAction('realign', @js(['field' => $line['field']]))">{{ __('Realign') }}</button>
                            @endif
                        </span>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <div class="admin-pad__rest" aria-hidden="true"></div>
</div>
