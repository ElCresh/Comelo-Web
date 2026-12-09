<?php

use Illuminate\Support\Facades\Auth;
use Livewire\Component;

new class extends Component {
    /**
     * Name of the device disconnected last, for the notice.
     */
    public ?string $disconnected = null;

    /**
     * Revoke one of the person's own app tokens: the phone gets a 401 at its next request and
     * goes back to the sign-in screen.
     */
    public function disconnect(int $token): void
    {
        $revoked = Auth::user()->tokens()->whereKey($token)->first();

        if ($revoked === null) {
            $this->disconnected = null;

            return;
        }

        $revoked->delete();

        $this->disconnected = $revoked->name;
    }

    public function render()
    {
        return $this->view([
            'devices' => Auth::user()->tokens()->latest()->latest('id')->get(['id', 'name', 'created_at', 'last_used_at']),
            'timezone' => Auth::user()->timezone ?: 'UTC',
        ])
            ->layout('layouts::settings', ['active' => 'devices'])
            ->title(__('Devices'));
    }
};
?>

<main class="comelo-settings-page">
    <h2 class="comelo-settings-page__title">{{ __('Devices') }}</h2>

    <section class="comelo-settings-section" aria-labelledby="devices-title">
        <h3 id="devices-title" class="comelo-settings-section__title">{{ __('Signed-in phones') }}</h3>
        <p class="comelo-settings-section__text">{{ __('Phones where you signed in with the Comelo app. Disconnect the ones you no longer use: they go back to the sign-in screen.') }}</p>

        <div role="status">
            @if ($disconnected !== null)
                <x-comelo.notice type="info">{{ __(':name disconnected.', ['name' => $disconnected]) }}</x-comelo.notice>
            @endif
        </div>

        @if ($devices->isEmpty())
            <p class="comelo-settings-section__text" data-test="no-devices">{{ __('No phone is signed in. Sign in from the Comelo app to see it here.') }}</p>
        @else
            <ul class="comelo-settings-list" data-test="devices">
                @foreach ($devices as $device)
                    @php
                        $signedIn = __('Signed in on :date', ['date' => $device->created_at->timezone($timezone)->isoFormat('LL')]);
                        $used = $device->last_used_at === null
                            ? __('Never used')
                            : __('Last used :time', ['time' => $device->last_used_at->diffForHumans()]);
                    @endphp
                    <li x-data="{ disconnectOpen: false }" wire:key="device-{{ $device->id }}">
                        <x-comelo.list-row :title="$device->name" :subtitle="$signedIn.' · '.$used">
                            <x-slot:actions>
                                <x-comelo.button type="button" variant="danger" x-on:click="disconnectOpen = true" data-test="disconnect-device">{{ __('Disconnect') }}<span class="comelo-sr-only"> {{ $device->name }}</span></x-comelo.button>
                            </x-slot:actions>
                        </x-comelo.list-row>

                        <x-comelo.confirm-sheet
                            :id="'disconnect-'.$device->id"
                            show="disconnectOpen"
                            :title="__('Disconnect this device?')"
                            :message="__('Disconnect :name? The phone goes back to the sign-in screen. Changes not synced yet stay on the phone until the next sign-in.', ['name' => $device->name])"
                            :confirm-label="__('Disconnect')"
                            danger
                            wire:click="disconnect({{ $device->id }})"
                            x-on:click="disconnectOpen = false"
                            data-test="confirm-disconnect-device"
                        />
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</main>
