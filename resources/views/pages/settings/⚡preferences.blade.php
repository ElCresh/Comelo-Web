<?php

use App\Domain\Accounts\SettingsRules;
use App\Domain\Accounts\TimeZones;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

new class extends Component {
    public string $locale = 'en';

    public string $timezone = 'UTC';

    public int|string $showcase_threshold_days = 7;

    public bool $notifications_enabled = true;

    public string $notification_time = '08:00';

    public string $notification_scope = 'due_soon';

    public bool $saved = false;

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $user = Auth::user();

        $this->locale = $user->locale;
        $this->timezone = $user->timezone;
        $this->showcase_threshold_days = (int) $user->showcase_threshold_days;
        $this->notifications_enabled = (bool) $user->notifications_enabled;
        $this->notification_time = $user->notification_time;
        $this->notification_scope = $user->notification_scope;
    }

    public function updated(): void
    {
        $this->saved = false;
    }

    /**
     * Save the settings after the same checks as the API (the Settings schema of the contract).
     */
    public function save(SettingsRules $rules): void
    {
        $user = Auth::user();

        $settings = [
            'locale' => $this->locale,
            'timezone' => $this->timezone,
            'showcase_threshold_days' => is_numeric($this->showcase_threshold_days) ? (int) $this->showcase_threshold_days : $this->showcase_threshold_days,
            'notifications_enabled' => $this->notifications_enabled,
            'notification_time' => $this->notification_time,
            'notification_scope' => $this->notification_scope,
            // Not edited here: it has its own page.
            'appearance' => $user->appearance,
        ];

        $this->resetErrorBag();

        $errors = $rules->errors($settings);

        if ($errors !== []) {
            $labels = $this->fieldLabels();

            foreach ($errors as $field => $messages) {
                // The contract names fields by key; show the label the person sees on the page.
                $this->addError($field, str_replace(array_keys($labels), array_values($labels), $messages[0]));
            }

            return;
        }

        // A legacy name is stored under its current one.
        $settings['timezone'] = $this->timezone = (new TimeZones)->canonical($settings['timezone']);

        $changedLocale = $user->locale !== $settings['locale'];

        $user->forceFill(collect($settings)->except('appearance')->all())->save();

        // The page is written in the saved language: load it again to show the new one.
        if ($changedLocale) {
            $this->redirect(route('settings.preferences'));

            return;
        }

        $this->saved = true;
    }

    /**
     * The visible label of each field, longest key first so that no key is cut by a shorter one.
     *
     * @return array<string, string>
     */
    private function fieldLabels(): array
    {
        $labels = [
            'locale' => __('Language'),
            'timezone' => __('Time zone'),
            'showcase_threshold_days' => __('Days before the showcase'),
            'notifications_enabled' => __('Daily notification'),
            'notification_time' => __('Notification time'),
            'notification_scope' => __('What to notify about'),
        ];

        // The contract messages may also spell a key out in words ("showcase threshold days").
        foreach ($labels as $key => $label) {
            $labels[str_replace('_', ' ', $key)] = $label;
        }

        uksort($labels, fn (string $a, string $b) => strlen($b) <=> strlen($a));

        return $labels;
    }

    /**
     * IANA time zone names for the search list.
     *
     * @return list<string>
     */
    public function timezones(): array
    {
        return \DateTimeZone::listIdentifiers(\DateTimeZone::ALL);
    }

    public function render()
    {
        return $this->view()
            ->layout('layouts::settings', ['active' => 'preferences'])
            ->title(__('Preferences'));
    }
};
?>

<main class="comelo-settings-page">
    <h2 class="comelo-settings-page__title">{{ __('Preferences') }}</h2>

    <form wire:submit="save" class="comelo-settings-page" novalidate>
        <section class="comelo-settings-section" aria-labelledby="language-title">
            <h3 id="language-title" class="comelo-settings-section__title">{{ __('Language and time') }}</h3>

            <x-comelo.choice-group
                name="locale"
                :label="__('Language')"
                :options="['en' => 'English', 'it' => 'Italiano']"
                :value="$locale"
                :error="$errors->first('locale')"
                wire:model="locale"
            />

            <div x-data="{ zone: '' }" x-init="zone = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; zone = @js((new TimeZones)->aliases())[zone] ?? zone; $nextTick(() => { if (! Array.from(document.getElementById('timezone-list').options).some((option) => option.value === zone)) zone = '' })">
                <x-comelo.field
                    name="timezone"
                    :label="__('Time zone')"
                    :hint="__('Start typing to search, for example Europe/Rome. Today is worked out in this time zone.')"
                    wire:model="timezone"
                    :error="$errors->first('timezone')"
                    list="timezone-list"
                    autocomplete="off"
                    autocapitalize="off"
                    spellcheck="false"
                    required
                />
                <datalist id="timezone-list" wire:ignore>
                    @foreach ($this->timezones() as $zone)
                        <option value="{{ $zone }}"></option>
                    @endforeach
                </datalist>

                @if ($timezone === 'UTC')
                    {{-- Shown by the script only when the browser reports another zone. --}}
                    <p class="comelo-settings-section__text" data-timezone-suggestion x-show="zone !== '' && zone !== $wire.timezone" x-cloak>
                        <span x-text="@js(__('Your browser reports the time zone :zone.')).replace(':zone', zone)"></span>
                        <button type="button" class="comelo-door__link comelo-focus" x-on:click="$wire.timezone = zone">{{ __('Use it') }}</button>
                    </p>
                @endif
            </div>
        </section>

        <section class="comelo-settings-section" aria-labelledby="showcase-title">
            <h3 id="showcase-title" class="comelo-settings-section__title">{{ __('Showcase') }}</h3>

            <x-comelo.field
                name="showcase_threshold_days"
                type="number"
                :label="__('Days before the showcase')"
                :hint="__('Items expiring within this many days (1 to 30) appear in the showcase.')"
                wire:model="showcase_threshold_days"
                :error="$errors->first('showcase_threshold_days')"
                min="1"
                max="30"
                inputmode="numeric"
                required
            />
        </section>

        <section class="comelo-settings-section" aria-labelledby="notifications-title">
            <h3 id="notifications-title" class="comelo-settings-section__title">{{ __('Notifications') }}</h3>
            <p class="comelo-settings-section__text">{{ __('Notifications are sent by the :app mobile app.', ['app' => config('app.name')]) }}</p>

            <x-comelo.switch
                name="notifications_enabled"
                :label="__('Daily notification')"
                :checked="$notifications_enabled"
                :error="$errors->first('notifications_enabled')"
                wire:model="notifications_enabled"
            />

            <x-comelo.time-field
                name="notification_time"
                :label="__('Notification time')"
                :hint="__('In your time zone.')"
                wire:model="notification_time"
                :error="$errors->first('notification_time')"
                required
            />

            <x-comelo.choice-group
                name="notification_scope"
                :label="__('What to notify about')"
                :options="['due_soon' => __('Expired, and expiring today or tomorrow'), 'threshold' => __('Everything within the showcase days')]"
                :value="$notification_scope"
                :error="$errors->first('notification_scope')"
                wire:model="notification_scope"
            />
        </section>

        <div class="comelo-settings-section">
            <div class="comelo-settings-section__actions">
                <x-comelo.button variant="primary" type="submit" data-test="update-preferences-button">{{ __('Save') }}</x-comelo.button>
            </div>

            <div role="status">
                @if ($saved)
                    <x-comelo.notice type="info">{{ __('Saved.') }}</x-comelo.notice>
                @endif
            </div>
        </div>
    </form>
</main>
