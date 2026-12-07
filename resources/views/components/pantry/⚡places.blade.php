<?php

use App\Domain\Households\HouseholdFor;
use App\Domain\Pantry\ContractErrorMap;
use App\Domain\Pantry\OperationNotice;
use App\Domain\Pantry\WebOperations;
use App\Models\Household;
use App\Models\Place;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public string $householdId;

    public bool $open = false;

    /**
     * list (the places with their buttons) or form (a new place, or the one in $editing).
     */
    #[Locked]
    public string $mode = 'list';

    /**
     * The id of the place being edited, null for a new one. Always a place of the household.
     */
    #[Locked]
    public ?string $editing = null;

    /**
     * @var array{type: string, message: string}|null
     */
    #[Locked]
    public ?array $notice = null;

    // Form values are untyped: a tampered value reaches the contract and comes back as a field error.

    public $name = '';

    public $type = 'other';

    public function mount(string $householdId): void
    {
        $this->householdId = $householdId;
    }

    #[On('open-places')]
    public function openForm(): void
    {
        $this->resetErrorBag();
        $this->reset('mode', 'editing', 'notice', 'name', 'type');
        $this->open = true;
    }

    public function startCreate(): void
    {
        $this->resetErrorBag();
        $this->reset('editing', 'notice', 'name', 'type');
        $this->mode = 'form';
    }

    /**
     * Opens the form on a place of the household; anything else is ignored.
     */
    public function startEdit($placeId = null): void
    {
        $place = $this->find($placeId);

        if ($place === null) {
            return;
        }

        $this->resetErrorBag();
        $this->notice = null;
        $this->editing = $place->getKey();
        $this->name = $place->name;
        $this->type = $place->type;
        $this->mode = 'form';
    }

    public function cancel(): void
    {
        $this->resetErrorBag();
        $this->reset('mode', 'editing', 'notice', 'name', 'type');
    }

    /**
     * Creates the place, or writes the fields of the one being edited that changed.
     */
    public function save(): void
    {
        $household = $this->household();

        if ($household === null) {
            $this->gone();

            return;
        }

        $name = self::text($this->name);

        if ($this->editing === null) {
            $max = $household->places()->max('position');

            $operation = ['type' => 'place.create', 'data' => [
                'place_id' => WebOperations::newId(),
                // An empty name is sent as it is, so the contract says it is needed.
                'name' => $name ?? '',
                'type' => $this->type,
                'position' => $max === null ? 0 : (int) $max + 1,
            ]];
        } else {
            $place = $household->places()->find($this->editing);

            if ($place === null) {
                $this->notice = OperationNotice::from(['status' => 'rejected', 'reason' => 'unknown_place'])->toArray();
                $this->reset('mode', 'editing');

                return;
            }

            $data = ['place_id' => $place->getKey()];

            if ($name !== $place->name) {
                $data['name'] = $name ?? '';
            }

            if ($this->type !== $place->type) {
                $data['type'] = $this->type;
            }

            if (count($data) === 1) {
                $this->cancel();

                return;
            }

            $operation = ['type' => 'place.update', 'data' => $data];
        }

        if ($this->apply($household, [$operation], ['data.name' => 'name', 'data.type' => 'type'])) {
            $this->reset('mode', 'editing', 'name', 'type');
        }
    }

    public function moveUp($placeId = null): void
    {
        $this->shift($placeId, -1);
    }

    public function moveDown($placeId = null): void
    {
        $this->shift($placeId, 1);
    }

    /**
     * Deletes a place; the contract rejects it with a reason when it still holds products.
     */
    public function delete($placeId = null): void
    {
        $household = $this->household();

        if ($household === null) {
            $this->gone();

            return;
        }

        $place = $this->find($placeId, $household);

        if ($place === null) {
            return;
        }

        $this->apply($household, [['type' => 'place.delete', 'data' => ['place_id' => $place->getKey()]]]);
    }

    /**
     * Swaps a place with its neighbour: the places are numbered by their order on screen and only
     * those whose position is not that number are sent.
     */
    protected function shift(mixed $placeId, int $direction): void
    {
        $household = $this->household();

        if ($household === null) {
            $this->gone();

            return;
        }

        $places = $this->ordered($household);
        $from = $this->indexOf($places, $placeId);
        $to = $from === null ? null : $from + $direction;

        if ($from === null || $to < 0 || $to >= count($places)) {
            return;
        }

        [$places[$from], $places[$to]] = [$places[$to], $places[$from]];

        $operations = [];

        foreach ($places as $position => $place) {
            if ($place->position !== $position) {
                $operations[] = ['type' => 'place.update', 'data' => ['place_id' => $place->getKey(), 'position' => $position]];
            }
        }

        if ($operations !== []) {
            $this->apply($household, $operations);
        }
    }

    /**
     * @param  list<array{type: string, data: array<string, mixed>}>  $operations
     * @param  array<string, string>  $fieldMap  contract path => form field
     */
    protected function apply(Household $household, array $operations, array $fieldMap = []): bool
    {
        $this->resetErrorBag();
        $this->notice = null;

        try {
            $result = app(WebOperations::class)->apply($household, Auth::user(), $operations);
        } catch (ModelNotFoundException) {
            $this->gone();

            return false;
        }

        if (! $result->valid()) {
            foreach (ContractErrorMap::toForm($result->errors(), $fieldMap) as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }

            return false;
        }

        $notice = OperationNotice::from($result->firstProblem());
        $this->notice = $notice?->toArray();

        // Applied or reduced, the page shows the new state; a rejection leaves everything as it was.
        $this->dispatch('pantry-changed');

        return $notice === null || $notice->type !== 'error';
    }

    /**
     * The household is no longer visible: close and let the page empty itself.
     */
    protected function gone(): void
    {
        $this->open = false;
        $this->dispatch('pantry-changed');
    }

    protected function household(): ?Household
    {
        try {
            return app(HouseholdFor::class)(Auth::user(), $this->householdId);
        } catch (ModelNotFoundException) {
            return null;
        }
    }

    /**
     * A place of this household (never deleted), resolved on the server from whatever the browser sent.
     */
    protected function find(mixed $placeId, ?Household $household = null): ?Place
    {
        $household ??= $this->household();

        if ($household === null || ! is_string($placeId) || $placeId === '') {
            return null;
        }

        return $household->places()->find($placeId);
    }

    /**
     * @return list<Place>
     */
    protected function ordered(Household $household): array
    {
        return $household->places()->orderBy('position')->orderBy('name')->orderBy('id')->get()->all();
    }

    /**
     * @param  list<Place>  $places
     */
    protected function indexOf(array $places, mixed $placeId): ?int
    {
        if (! is_string($placeId)) {
            return null;
        }

        foreach ($places as $index => $place) {
            if ($place->getKey() === $placeId) {
                return $index;
            }
        }

        return null;
    }

    /**
     * A text field trimmed, null when empty; anything but text is passed on for the contract.
     */
    protected static function text(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * @return array<string, string>
     */
    protected static function types(): array
    {
        return [
            'fridge' => __('Fridge'),
            'freezer' => __('Freezer'),
            'pantry' => __('Cupboard'),
            'other' => __('Other'),
        ];
    }

    public function render()
    {
        $household = $this->open ? $this->household() : null;

        return $this->view([
            'places' => $household === null ? [] : $this->ordered($household),
            'types' => self::types(),
        ]);
    }
};
?>

<div class="comelo-places">
    @if ($open)
        <x-comelo.sheet :title="$mode === 'form' ? ($editing === null ? __('New place') : __('Edit place')) : __('Places')" show="$wire.open" id="places" wire:key="places-{{ $mode }}">
            @if ($notice !== null)
                <x-comelo.notice :type="$notice['type']">{{ $notice['message'] }}</x-comelo.notice>
            @endif

            @if ($mode === 'form')
                <form class="comelo-item-sheet__form" wire:submit="save">
                    @error(ContractErrorMap::GENERAL)
                        <x-comelo.notice type="error">{{ $message }}</x-comelo.notice>
                    @enderror

                    <x-comelo.field :label="__('Name')" name="name" id="place-name" :error="$errors->first('name')" wire:model="name" :autofocus="true" />

                    <div @class(['comelo-field', 'has-error' => $errors->has('type')])>
                        <label for="place-type" class="comelo-field__label">{{ __('Type') }}</label>
                        <div class="comelo-field__well">
                            <select id="place-type" name="type" class="comelo-field__input comelo-field__input--select" wire:model="type">
                                @foreach ($types as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        @error('type')
                            <p class="comelo-field__error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="comelo-item-sheet__actions">
                        <x-comelo.button wire:click="cancel">{{ __('Back') }}</x-comelo.button>
                        <x-comelo.button type="submit" variant="primary">{{ __('Save') }}</x-comelo.button>
                    </div>
                </form>
            @else
                <ul class="comelo-places__list">
                    @foreach ($places as $place)
                        <li class="comelo-places__item" wire:key="place-{{ $place->getKey() }}" x-data="{ deleteOpen: false }">
                            <span class="comelo-places__text">
                                <span class="comelo-places__name">{{ $place->name }}</span>
                                <span class="comelo-places__type">{{ $types[$place->type] ?? $types['other'] }}</span>
                            </span>
                            <span class="comelo-places__buttons">
                                <button type="button" class="comelo-places__button comelo-focus" wire:click="moveUp('{{ $place->getKey() }}')" @disabled($loop->first) aria-label="{{ __('Move :name up', ['name' => $place->name]) }}">
                                    <svg viewBox="0 0 20 20" aria-hidden="true"><path d="m5 12.5 5-5 5 5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </button>
                                <button type="button" class="comelo-places__button comelo-focus" wire:click="moveDown('{{ $place->getKey() }}')" @disabled($loop->last) aria-label="{{ __('Move :name down', ['name' => $place->name]) }}">
                                    <svg viewBox="0 0 20 20" aria-hidden="true"><path d="m5 7.5 5 5 5-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </button>
                                <button type="button" class="comelo-places__button comelo-places__button--text comelo-focus" wire:click="startEdit('{{ $place->getKey() }}')" aria-label="{{ __('Edit :name', ['name' => $place->name]) }}">{{ __('Edit') }}</button>
                                <button
                                    type="button"
                                    class="comelo-places__button comelo-places__button--text comelo-focus"
                                    x-on:click="deleteOpen = true"
                                    aria-label="{{ __('Delete :name', ['name' => $place->name]) }}"
                                >{{ __('Delete') }}</button>
                            </span>

                            <x-comelo.confirm-sheet
                                :id="'delete-place-'.$place->getKey()"
                                show="deleteOpen"
                                :title="__('Delete this place?')"
                                :message="__('Delete :name? Only an empty place can be deleted.', ['name' => $place->name])"
                                :confirm-label="__('Delete')"
                                danger
                                wire:click="delete('{{ $place->getKey() }}')"
                                x-on:click="deleteOpen = false"
                                data-test="confirm-delete-place"
                            />
                        </li>
                    @endforeach
                </ul>

                <div class="comelo-item-sheet__actions">
                    <x-comelo.button variant="primary" class="is-wide" wire:click="startCreate">{{ __('Add place') }}</x-comelo.button>
                </div>
            @endif
        </x-comelo.sheet>
    @endif
</div>
