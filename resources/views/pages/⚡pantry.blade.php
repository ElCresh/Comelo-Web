<?php

use App\Concerns\ValidatesHouseholdName;
use App\Domain\Contract\ContractValidator;
use App\Domain\Households\CreateHousehold;
use App\Domain\Households\HouseholdFor;
use App\Domain\Households\HouseholdList;
use App\Domain\Pantry\ActiveHousehold;
use App\Domain\Pantry\PantryView;
use App\Models\Household;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Js;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    use ValidatesHouseholdName;

    /**
     * The household on the page; null shows the empty page.
     */
    #[Locked]
    public ?string $householdId = null;

    /**
     * The household's last_seq when the data on the page was read.
     */
    #[Locked]
    public int $cursor = 0;

    /**
     * The name typed on the empty page for the first household.
     */
    public string $name = '';

    /**
     * The household as loaded during this request, once its access has been checked.
     */
    protected ?Household $household = null;

    public function mount(ActiveHousehold $activeHousehold): void
    {
        $household = $activeHousehold->for(Auth::user());

        if ($household !== null) {
            $activeHousehold->remember(Auth::user(), $household);
            $this->householdId = $household->getKey();
        }
    }

    /**
     * Shows another household of the person. A household they do not belong to is a 404 and
     * nothing changes.
     */
    public function switchHousehold(string $id, ActiveHousehold $activeHousehold): void
    {
        $household = app(HouseholdFor::class)(Auth::user(), $id);

        $activeHousehold->remember(Auth::user(), $household);

        $this->household = $household;
        $this->householdId = $household->getKey();
    }

    /**
     * Creates the first household from the empty page, with the default places in the person's
     * language, and shows it.
     */
    public function createHousehold(CreateHousehold $createHousehold, ContractValidator $contract, ActiveHousehold $activeHousehold): void
    {
        $user = Auth::user();

        // Someone who already belongs to a household has nothing to create here.
        if ($this->householdId !== null || $user->households()->exists()) {
            return;
        }

        $name = trim($this->name) === '' ? __('comelo.households.default_name', [], $user->locale) : trim($this->name);

        if (! $this->householdNameIsValid($contract, 'HouseholdCreate', $name)) {
            return;
        }

        $household = $createHousehold($user, $name, $user->locale);

        $activeHousehold->remember($user, $household);

        $this->name = '';
        $this->household = $household;
        $this->householdId = $household->getKey();
    }

    /**
     * Reloads the page data only when the household changed since it was read; a household the
     * person can no longer see leaves the page empty.
     */
    public function checkForChanges(): void
    {
        if ($this->householdId === null) {
            $this->skipRender();

            return;
        }

        $household = $this->accessibleHousehold();

        if ($household !== null && $household->last_seq === $this->cursor) {
            $this->skipRender();
        }
    }

    /**
     * A sheet or form changed the pantry: render() reads it again (and the cursor with it).
     */
    #[On('pantry-changed')]
    public function refresh(): void {}

    /**
     * Click handler that opens the product sheet on a line, optionally on a panel ("edit").
     */
    protected function sheetCall(string $key, ?string $mode = null): string
    {
        $parameters = 'key: '.Js::from($key).($mode === null ? '' : ', mode: '.Js::from($mode));

        return "\$dispatchTo('pantry.item-sheet', 'open-sheet', { {$parameters} })";
    }

    /**
     * The household of the page if the person is still a member and it is not deleted.
     */
    protected function accessibleHousehold(): ?Household
    {
        if ($this->householdId === null) {
            return null;
        }

        try {
            return $this->household ??= app(HouseholdFor::class)(Auth::user(), $this->householdId);
        } catch (ModelNotFoundException) {
            return null;
        }
    }

    public function render()
    {
        $household = $this->accessibleHousehold();
        $pantry = $household === null ? null : app(PantryView::class)($household, Auth::user());

        $this->householdId = $household?->getKey();
        $switchable = $household === null ? collect() : app(HouseholdList::class)(Auth::user());
        $this->cursor = $pantry->cursor ?? 0;

        return $this->view(['pantry' => $pantry, 'households' => $switchable])
            ->layout('layouts::pantry')
            ->title(__('Use soon'));
    }
};
?>

<div class="comelo-pantry" x-data="comeloPantry">
    <x-comelo.wood-bar
        :title="__('Use soon')"
        :settings-href="route('settings')"
        :search="$pantry !== null"
        x-model="query"
    >
        @if ($households->count() > 1)
            <x-slot:switcher>
                <div class="comelo-bar__switcher" data-test="household-switcher">
                    <label for="household-switcher" class="comelo-sr-only">{{ __('Household') }}</label>
                    <select
                        id="household-switcher"
                        class="comelo-focus"
                        x-on:change="$wire.switchHousehold($event.target.value)"
                    >
                        @foreach ($households as $option)
                            <option value="{{ $option->getKey() }}" @selected($option->getKey() === $pantry->household->getKey())>{{ $option->name }}</option>
                        @endforeach
                    </select>
                </div>
            </x-slot:switcher>
        @endif
    </x-comelo.wood-bar>

    <x-comelo.wall class="comelo-pantry__wall">
        @if ($pantry === null)
            <div class="comelo-pantry__pad comelo-pantry__pad--alone">
                <x-comelo.pad :title="__('You are not in a household yet')">
                    <p class="comelo-pantry__note">{{ __('Create a household here, or open the invitation link a member sent you.') }}</p>

                    <form class="comelo-pantry__create" wire:submit="createHousehold" novalidate data-test="create-household">
                        <x-comelo.field
                            name="name"
                            id="first-household-name"
                            :label="__('Household name')"
                            :hint="__('Leave it empty to call it :name.', ['name' => __('comelo.households.default_name', [], auth()->user()->locale)])"
                            wire:model="name"
                            :error="$errors->first('name')"
                            maxlength="100"
                            autocomplete="off"
                        />
                        <div class="comelo-pantry__create-actions">
                            <x-comelo.button variant="primary" type="submit" data-test="create-household-button">{{ __('Create a household') }}</x-comelo.button>
                        </div>
                    </form>

                    <x-slot:footer>
                        <a class="comelo-pantry__source comelo-focus" href="{{ config('comelo.source_url') }}" target="_blank" rel="noopener">{{ __('Source code') }}</a>
                    </x-slot:footer>
                </x-comelo.pad>
            </div>
        @else
            <div class="comelo-pantry__shelf">
                @if ($pantry->showcase === [])
                    <x-comelo.shelf :label="__('Use soon')" />
                @else
                    <x-comelo.shelf :label="__('Use soon')">
                        @foreach ($pantry->showcase as $row)
                            <x-comelo.package
                                wire:key="package-{{ $row->key }}"
                                :name="$row->name"
                                :urgency="$row->urgency"
                                :expiry-label="$row->expiryLabel"
                                :shape="$row->shape"
                                :uid="'package-'.$row->key"
                                data-name="{{ $row->searchName }}"
                                x-show="matches($el.dataset.name)"
                                wire:click="{{ $this->sheetCall($row->key) }}"
                            />
                        @endforeach
                    </x-comelo.shelf>
                @endif
            </div>

            <div class="comelo-pantry__pad">
                <nav class="comelo-pantry__tabs" aria-label="{{ __('Places') }}">
                    @foreach ($pantry->places as $group)
                        @php($placeId = Js::from($group['place']->getKey()))
                        <x-comelo.place-tab
                            wire:key="tab-{{ $group['place']->getKey() }}"
                            :place="$group['place']"
                            :active="$loop->first"
                            x-on:click.prevent="go({{ $placeId }})"
                            x-bind:class="{ 'is-active': active === {{ $placeId }} }"
                            x-bind:aria-current="active === {{ $placeId }} ? 'true' : null"
                        />
                    @endforeach
                </nav>

                <x-comelo.pad :title="__('The whole pantry')">
                    @foreach ($pantry->places as $group)
                        <div
                            class="comelo-pantry__place"
                            wire:key="place-{{ $group['place']->getKey() }}"
                            data-place-group="{{ $group['place']->getKey() }}"
                            x-init="watchPlace($el)"
                        >
                            <x-comelo.place-divider :place="$group['place']" :count="count($group['rows'])" />

                            @foreach ($group['rows'] as $row)
                                <x-comelo.pad-row
                                    wire:key="row-{{ $row->key }}"
                                    :name="$row->name"
                                    :brand="$row->brand"
                                    :quantity="$row->listQuantity"
                                    :urgency="$row->urgency"
                                    :expiry-label="$row->expiryLabel"
                                    :action="$this->sheetCall($row->key)"
                                    :edit-action="$this->sheetCall($row->key, 'edit')"
                                    data-name="{{ $row->searchName }}"
                                    x-show="matches($el.dataset.name)"
                                />
                            @endforeach
                        </div>
                    @endforeach

                    <x-slot:footer>
                        <div class="comelo-pantry__footer">
                            <span class="comelo-pantry__buttons">
                                <x-comelo.button variant="primary" wire:click="$dispatchTo('pantry.add-product', 'open-add-product')">{{ __('Add product') }}</x-comelo.button>
                                <x-comelo.button wire:click="$dispatchTo('pantry.places', 'open-places')">{{ __('Manage places') }}</x-comelo.button>
                            </span>
                            <a class="comelo-pantry__source comelo-focus" href="{{ config('comelo.source_url') }}" target="_blank" rel="noopener">{{ __('Source code') }}</a>
                        </div>
                    </x-slot:footer>
                </x-comelo.pad>
            </div>
        @endif
    </x-comelo.wall>

    @if ($pantry !== null)
        <livewire:pantry.item-sheet :household-id="$pantry->household->getKey()" wire:key="item-sheet-{{ $pantry->household->getKey() }}" />
        <livewire:pantry.add-product :household-id="$pantry->household->getKey()" wire:key="add-product-{{ $pantry->household->getKey() }}" />
        <livewire:pantry.places :household-id="$pantry->household->getKey()" wire:key="places-{{ $pantry->household->getKey() }}" />
    @endif
</div>
