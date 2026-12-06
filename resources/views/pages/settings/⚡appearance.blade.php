<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Component;

new class extends Component {
    public string $appearance = 'system';

    public bool $saved = false;

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->appearance = Auth::user()->appearance;
    }

    /**
     * Save the choice at once; the page applies it in the browser without a reload.
     */
    public function updatedAppearance(): void
    {
        $this->saved = false;

        $this->validate(['appearance' => ['required', Rule::in(['system', 'light', 'dark'])]]);

        Auth::user()->forceFill(['appearance' => $this->appearance])->save();

        $this->saved = true;
    }

    public function render()
    {
        return $this->view()
            ->layout('layouts::settings', ['active' => 'appearance'])
            ->title(__('Appearance'));
    }
};
?>

<main class="entro-settings-page">
    <h2 class="entro-settings-page__title">{{ __('Appearance') }}</h2>

    <section class="entro-settings-section" aria-labelledby="appearance-title">
        <h3 id="appearance-title" class="entro-settings-section__title">{{ __('Day or evening') }}</h3>
        <p class="entro-settings-section__text">{{ __('Automatic follows the light or dark mode of your device. The choice is saved on your account and is the same in every browser.') }}</p>

        <x-entro.choice-group
            name="appearance"
            :label="__('Appearance')"
            :options="['light' => __('Day'), 'dark' => __('Evening'), 'system' => __('Automatic')]"
            :value="$appearance"
            :error="$errors->first('appearance')"
            wire:model.live="appearance"
            x-on:change="window.entroSetAppearance($event.target.value)"
        />

        <div role="status">
            @if ($saved)
                <x-entro.notice type="info">{{ __('Saved.') }}</x-entro.notice>
            @endif
        </div>
    </section>
</main>
