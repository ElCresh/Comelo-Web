<?php

use App\Domain\Households\HouseholdFor;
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
    public function sheetCall(string $key, ?string $mode = null): string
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
        $this->cursor = $pantry->cursor ?? 0;

        return $this->view(['pantry' => $pantry])
            ->layout('layouts::pantry')
            ->title(__('Use soon'));
    }
};
?>

<div class="entro-pantry" x-data="entroPantry">
    <x-entro.wood-bar
        :title="__('Use soon')"
        :settings-href="route('profile.edit')"
        :search="$pantry !== null"
        x-model="query"
    />

    <x-entro.wall class="entro-pantry__wall">
        @if ($pantry === null)
            <div class="entro-pantry__pad entro-pantry__pad--alone">
                <x-entro.pad :title="__('You are not in a household yet')">
                    <p class="entro-pantry__note">{{ __('Create a household in the Entro app, or open the invitation link a member sent you.') }}</p>

                    <x-slot:footer>
                        <a class="entro-pantry__source entro-focus" href="{{ config('entro.source_url') }}" target="_blank" rel="noopener">{{ __('Source code') }}</a>
                    </x-slot:footer>
                </x-entro.pad>
            </div>
        @else
            <div class="entro-pantry__shelf">
                @if ($pantry->showcase === [])
                    <x-entro.shelf :label="__('Use soon')" />
                @else
                    <x-entro.shelf :label="__('Use soon')">
                        @foreach ($pantry->showcase as $row)
                            <x-entro.package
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
                    </x-entro.shelf>
                @endif
            </div>

            <div class="entro-pantry__pad">
                <nav class="entro-pantry__tabs" aria-label="{{ __('Places') }}">
                    @foreach ($pantry->places as $group)
                        @php($placeId = Js::from($group['place']->getKey()))
                        <x-entro.place-tab
                            wire:key="tab-{{ $group['place']->getKey() }}"
                            :place="$group['place']"
                            :active="$loop->first"
                            x-on:click.prevent="go({{ $placeId }})"
                            x-bind:class="{ 'is-active': active === {{ $placeId }} }"
                            x-bind:aria-current="active === {{ $placeId }} ? 'true' : null"
                        />
                    @endforeach
                    <button type="button" class="entro-pantry__places entro-focus" wire:click="$dispatchTo('pantry.places', 'open-places')">{{ __('Manage places') }}</button>
                </nav>

                <x-entro.pad :title="__('The whole pantry')">
                    @foreach ($pantry->places as $group)
                        <div
                            class="entro-pantry__place"
                            wire:key="place-{{ $group['place']->getKey() }}"
                            data-place-group="{{ $group['place']->getKey() }}"
                            x-init="watchPlace($el)"
                        >
                            <x-entro.place-divider :place="$group['place']" :count="count($group['rows'])" />

                            @foreach ($group['rows'] as $row)
                                <x-entro.pad-row
                                    wire:key="row-{{ $row->key }}"
                                    :name="$row->name"
                                    :quantity="$row->quantity"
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
                        <div class="entro-pantry__footer">
                            <span class="entro-pantry__buttons">
                                <x-entro.button variant="primary" wire:click="$dispatchTo('pantry.add-product', 'open-add-product')">{{ __('Add product') }}</x-entro.button>
                                <x-entro.button wire:click="$dispatchTo('pantry.places', 'open-places')">{{ __('Manage places') }}</x-entro.button>
                            </span>
                            <a class="entro-pantry__source entro-focus" href="{{ config('entro.source_url') }}" target="_blank" rel="noopener">{{ __('Source code') }}</a>
                        </div>
                    </x-slot:footer>
                </x-entro.pad>
            </div>
        @endif
    </x-entro.wall>

    @if ($pantry !== null)
        <livewire:pantry.item-sheet :household-id="$pantry->household->getKey()" wire:key="item-sheet-{{ $pantry->household->getKey() }}" />
        <livewire:pantry.add-product :household-id="$pantry->household->getKey()" wire:key="add-product-{{ $pantry->household->getKey() }}" />
        <livewire:pantry.places :household-id="$pantry->household->getKey()" wire:key="places-{{ $pantry->household->getKey() }}" />
    @endif
</div>
