<?php

use App\Concerns\ValidatesHouseholdName;
use App\Domain\Contract\ContractValidator;
use App\Domain\Households\CreateHousehold;
use App\Domain\Households\HouseholdList;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

new class extends Component {
    use ValidatesHouseholdName;

    public string $name = '';

    /**
     * Create a household owned by the person, with the default places in their language, and open it.
     */
    public function create(CreateHousehold $createHousehold, ContractValidator $contract): void
    {
        $name = trim($this->name);

        if (! $this->householdNameIsValid($contract, 'HouseholdCreate', $name)) {
            return;
        }

        $user = Auth::user();

        $household = $createHousehold($user, $name, $user->locale);

        $this->redirect(route('settings.household', $household->id), navigate: true);
    }

    public function render()
    {
        return $this->view([
            'households' => app(HouseholdList::class)(Auth::user()),
        ])
            ->layout('layouts::settings', ['active' => 'households'])
            ->title(__('Households'));
    }
};
?>

<main class="comelo-settings-page">
    <h2 class="comelo-settings-page__title">{{ __('Households') }}</h2>

    <section class="comelo-settings-section" aria-labelledby="households-title">
        <h3 id="households-title" class="comelo-settings-section__title">{{ __('Your households') }}</h3>

        @if ($households->isEmpty())
            <p class="comelo-settings-section__text">{{ __('You do not belong to any household yet. Create one below, or open an invitation link.') }}</p>
        @else
            <ul class="comelo-settings-list" data-test="households">
                @foreach ($households as $household)
                    <li>
                        <x-comelo.list-row
                            :title="$household->name"
                            :subtitle="($household->pivot->role === 'owner' ? __('Owner') : __('Member')).' · '.trans_choice('{1} :count member|[0,*] :count members', (int) $household->members_count).' · '.trans_choice('{1} :count place|[0,*] :count places', (int) $household->places_count)"
                        >
                            <x-slot:actions>
                                <x-comelo.button :href="route('settings.household', $household->id)" wire:navigate>{{ __('Open') }}<span class="comelo-sr-only"> {{ $household->name }}</span></x-comelo.button>
                            </x-slot:actions>
                        </x-comelo.list-row>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="comelo-settings-section" aria-labelledby="new-household-title">
        <h3 id="new-household-title" class="comelo-settings-section__title">{{ __('New household') }}</h3>
        <p class="comelo-settings-section__text">{{ __('It starts with these places: :places.', ['places' => collect(\App\Domain\Households\CreateHousehold::PLACES)->map(fn (string $type) => __('comelo.places.'.$type))->implode(', ')]) }}</p>

        <form wire:submit="create" class="comelo-settings-section" novalidate>
            <x-comelo.field
                name="name"
                id="new-household-name"
                :label="__('Name')"
                wire:model="name"
                :error="$errors->first('name')"
                required
                maxlength="100"
                autocomplete="off"
            />

            <div class="comelo-settings-section__actions">
                <x-comelo.button variant="primary" type="submit" data-test="create-household-button">{{ __('+ New household') }}</x-comelo.button>
            </div>
        </form>
    </section>
</main>
