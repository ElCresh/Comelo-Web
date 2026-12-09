<?php

use App\Domain\Households\HouseholdFor;
use App\Domain\PieceName;
use App\Domain\Pantry\ContractErrorMap;
use App\Domain\Pantry\OperationNotice;
use App\Domain\Pantry\PantryData;
use App\Domain\Pantry\PantryRow;
use App\Domain\Pantry\PantryView;
use App\Domain\Pantry\WebOperations;
use App\Models\Household;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public string $householdId;

    /**
     * Key of the pantry line the sheet was opened on, and the ids of its items at that time:
     * if another device empties the oldest item, the line is found again by its other items.
     */
    #[Locked]
    public ?string $rowKey = null;

    #[Locked]
    public array $itemIds = [];

    /**
     * Packages in the line when the sheet was opened: the counter goes up to this number.
     */
    #[Locked]
    public int $rowCount = 0;

    /**
     * Shape of the product when the line counts pieces (it names them), null when it counts packages.
     */
    #[Locked]
    public ?string $rowShape = null;

    /**
     * The pieces per package the person saw when asked to confirm the split: the split uses this
     * number, whatever the product says by then.
     */
    #[Locked]
    public int $splitUnits = 0;

    /**
     * Values of the forms when the sheet was opened: only the fields changed are sent.
     */
    #[Locked]
    public array $original = [];

    /**
     * Whether the person used the pieces per pack counter of the product form since the sheet was
     * opened: a product without a decision starts at 1 there, and only a touched counter is sent.
     */
    #[Locked]
    public bool $unitsTouched = false;

    /**
     * Outcome of the last action that was not fully applied.
     *
     * @var array{type: string, message: string}|null
     */
    #[Locked]
    public ?array $notice = null;

    public bool $open = false;

    /**
     * Confirmation sheets of the actions that cannot be taken back easily.
     */
    public bool $confirmDiscard = false;

    public bool $confirmRemove = false;

    public bool $confirmSplit = false;

    /**
     * Panel of the sheet: actions, move or edit. Switched in the browser.
     */
    public string $mode = 'actions';

    public $count = 1;

    public $openedShelfLifeDays = null;

    public ?string $expiryDate = null;

    public bool $expiryMonthOnly = false;

    public ?string $openedOn = null;

    public $itemOpenedShelfLifeDays = null;

    public ?string $productName = null;

    public ?string $productBrand = null;

    public ?string $productShape = null;

    public ?string $productBarcode = null;

    public $productTypicalShelfLifeDays = null;

    public $productUnitsPerPackage = null;

    public function mount(string $householdId): void
    {
        $this->householdId = $householdId;
    }

    #[On('open-sheet')]
    public function openSheet(string $key, string $mode = 'actions'): void
    {
        $this->resetErrorBag();
        $this->notice = null;
        $this->confirmDiscard = false;
        $this->confirmRemove = false;
        $this->confirmSplit = false;
        $this->splitUnits = 0;
        $this->rowKey = $key;
        $this->itemIds = [$key];

        $pantry = $this->pantry();
        $row = $pantry?->row($key);

        if ($row === null) {
            $this->gone($pantry !== null);

            return;
        }

        $item = $row->oldest();
        $product = $row->product;

        $this->itemIds = $row->itemIds;
        $this->rowCount = $row->count;
        $this->rowShape = $row->countsPieces ? $row->shape : null;
        $this->mode = in_array($mode, ['actions', 'move', 'edit'], true) ? $mode : 'actions';
        $this->count = 1;
        $this->openedShelfLifeDays = $product->opened_shelf_life_days;

        $this->expiryDate = $item->expiry_date;
        $this->expiryMonthOnly = (bool) $item->expiry_month_only;
        $this->openedOn = $item->opened_on;
        $this->itemOpenedShelfLifeDays = $item->opened_shelf_life_days;

        $this->productName = $product->name;
        $this->productBrand = $product->brand;
        $this->productShape = $product->shape;
        $this->productBarcode = $product->barcode;
        $this->productTypicalShelfLifeDays = $product->typical_shelf_life_days;
        $this->productUnitsPerPackage = $product->units_per_package ?? 1;
        $this->unitsTouched = false;

        $this->original = [
            'item' => [
                'expiry_date' => $item->expiry_date,
                'expiry_month_only' => (bool) $item->expiry_month_only,
                'opened_on' => $item->opened_on,
                'opened_shelf_life_days' => $item->opened_shelf_life_days,
            ],
            'product' => [
                'name' => $product->name,
                'brand' => $product->brand,
                'shape' => $product->shape,
                'barcode' => $product->barcode,
                'typical_shelf_life_days' => $product->typical_shelf_life_days,
                'units_per_package' => $product->units_per_package,
            ],
        ];

        $this->open = true;
    }

    public function updatedProductUnitsPerPackage(): void
    {
        $this->unitsTouched = true;
    }

    public function consume(): void
    {
        $this->take('item.consume');
    }

    /**
     * Asks to confirm throwing away the packages of the counter; nothing is changed yet.
     */
    public function askDiscard(): void
    {
        $this->confirmDiscard = $this->countFits();
    }

    public function discard(): void
    {
        $this->confirmDiscard = false;
        $this->take('item.discard');
    }

    /**
     * Asks to confirm deleting the packages of the counter; nothing is changed yet.
     */
    public function askRemove(): void
    {
        $this->confirmRemove = $this->countFits();
    }

    public function remove(): void
    {
        $this->confirmRemove = false;
        $this->take('item.remove');
    }

    /**
     * Adds one whole pack to the oldest item of the line: N pieces for a line of pieces, one
     * package otherwise. The sheet stays open on the new count.
     */
    public function addPack(): void
    {
        [$household, $row] = $this->current();

        if ($row === null || $row->opened) {
            return;
        }

        $this->apply($household, [['type' => 'item.add', 'data' => [
            'item_id' => $row->oldest()->getKey(),
            'product_id' => $row->product->getKey(),
            'place_id' => $row->placeId,
            'count' => self::packStep($row),
        ]]], [], keepOpen: true);
    }

    /**
     * Removes one whole pack from the line, oldest item first. Decided on the line as it is
     * now, so that a second quick tap never takes the last pack. The sheet stays open.
     */
    public function removePack(): void
    {
        [$household, $row] = $this->current();

        if ($row === null || $row->opened || $row->count <= self::packStep($row)) {
            return;
        }

        $this->apply($household, [['type' => 'item.remove', 'data' => [
            'item_id' => $row->oldest()->getKey(),
            'count' => self::packStep($row),
        ]]], [], keepOpen: true);
    }

    /**
     * Asks to confirm splitting the packages of the line into pieces; nothing is changed yet.
     */
    public function askSplit(): void
    {
        [, $row] = $this->current();

        $units = $row?->product->units_per_package;

        if ($row === null || $row->countsPieces || ! is_int($units) || $units < 2) {
            $this->confirmSplit = false;

            return;
        }

        $this->splitUnits = $units;
        $this->confirmSplit = true;
    }

    /**
     * Splits every item of the line into pieces, with the pieces per package that were confirmed.
     */
    public function split(): void
    {
        $this->confirmSplit = false;
        $units = $this->splitUnits;
        $this->splitUnits = 0;

        [$household, $row] = $this->current();

        if ($row === null || $row->countsPieces || $units < 2) {
            return;
        }

        $operations = array_map(
            fn (string $itemId): array => ['type' => 'item.split', 'data' => [
                'item_id' => $itemId,
                'units_per_package' => $units,
                'new_item_id' => WebOperations::newId(),
            ]],
            $row->itemIds,
        );

        $this->apply($household, $operations, []);
    }

    /**
     * Opens one package of the line; the rest stays closed.
     */
    public function useSome(): void
    {
        [$household, $row] = $this->current();

        if ($row === null || $row->opened) {
            return;
        }

        $data = [
            'item_id' => $row->oldest()->getKey(),
            'new_item_id' => WebOperations::newId(),
            'opened_on' => $this->today(),
        ];

        $days = self::number($this->openedShelfLifeDays);

        if ($days !== null) {
            $data['opened_shelf_life_days'] = $days;
        }

        $this->apply($household, [['type' => 'item.open', 'data' => $data]], [
            'data.opened_shelf_life_days' => 'openedShelfLifeDays',
        ]);
    }

    /**
     * Moves the packages of the counter to another place, into the identical line already there
     * if there is one.
     */
    public function moveTo(string $placeId): void
    {
        [$household, $row, $pantry] = $this->current();

        if ($row === null || ! $this->countFits()) {
            return;
        }

        $this->apply($household, [['type' => 'item.move', 'data' => [
            'item_id' => $row->oldest()->getKey(),
            'count' => self::number($this->count),
            'place_id' => $placeId,
            'target_item_id' => self::identicalIn($pantry, $row, $placeId) ?? WebOperations::newId(),
        ]]], ['data.count' => 'count']);
    }

    /**
     * Writes the expiry and the opening data changed in the form on every item of the line.
     */
    public function saveItem(): void
    {
        [$household, $row] = $this->current();

        if ($row === null) {
            return;
        }

        $original = $this->original['item'];
        $data = [];
        $expiry = self::text($this->expiryDate);

        if ($expiry !== $original['expiry_date'] || $this->expiryMonthOnly !== $original['expiry_month_only']) {
            $data['expiry_date'] = $expiry;
            $data['expiry_month_only'] = $this->expiryMonthOnly;
        }

        if ($row->opened) {
            $openedOn = self::text($this->openedOn);
            $days = self::number($this->itemOpenedShelfLifeDays);

            if ($openedOn !== $original['opened_on']) {
                $data['opened_on'] = $openedOn;
            }

            if ($days !== $original['opened_shelf_life_days']) {
                $data['opened_shelf_life_days'] = $days;
            }
        }

        if ($data === []) {
            $this->open = false;

            return;
        }

        $operations = array_map(
            fn (string $itemId): array => ['type' => 'item.update', 'data' => ['item_id' => $itemId] + $data],
            $row->itemIds,
        );

        $this->apply($household, $operations, [
            'data.expiry_date' => 'expiryDate',
            'data.expiry_month_only' => 'expiryMonthOnly',
            'data.opened_on' => 'openedOn',
            'data.opened_shelf_life_days' => 'itemOpenedShelfLifeDays',
        ], keepOpenWhenRejected: true, reasonFields: ['opened_on_required' => 'openedOn']);
    }

    /**
     * Writes the product fields changed in the form.
     */
    public function saveProduct(): void
    {
        [$household, $row] = $this->current();

        if ($row === null) {
            return;
        }

        $values = [
            'name' => self::text($this->productName),
            'brand' => self::text($this->productBrand),
            'shape' => self::text($this->productShape),
            'barcode' => self::text($this->productBarcode),
            'typical_shelf_life_days' => self::number($this->productTypicalShelfLifeDays),
            'units_per_package' => self::number($this->productUnitsPerPackage),
        ];

        // The pieces per pack can be changed but not emptied: an empty field changes nothing, and a
        // product without a decision keeps none until the counter is used.
        if ($values['units_per_package'] === null || ($this->original['product']['units_per_package'] === null && ! $this->unitsTouched)) {
            unset($values['units_per_package']);
        }

        $data = array_filter(
            $values,
            fn ($value, string $field): bool => $value !== $this->original['product'][$field],
            ARRAY_FILTER_USE_BOTH,
        );

        if ($data === []) {
            $this->open = false;

            return;
        }

        $this->apply($household, [['type' => 'product.update', 'data' => ['product_id' => $row->product->getKey()] + $data]], [
            'data.name' => 'productName',
            'data.brand' => 'productBrand',
            'data.shape' => 'productShape',
            'data.barcode' => 'productBarcode',
            'data.typical_shelf_life_days' => 'productTypicalShelfLifeDays',
            'data.units_per_package' => 'productUnitsPerPackage',
        ], keepOpenWhenRejected: true, reasonFields: [
            'invalid_barcode' => 'productBarcode',
            'barcode_in_use' => 'productBarcode',
            'invalid_data' => 'productName',
        ]);
    }

    /**
     * consume, discard or remove the packages of the counter, oldest first.
     */
    protected function take(string $type): void
    {
        [$household, $row] = $this->current();

        if ($row === null || ! $this->countFits()) {
            return;
        }

        $this->apply($household, [['type' => $type, 'data' => [
            'item_id' => $row->oldest()->getKey(),
            'count' => self::number($this->count),
        ]]], ['data.count' => 'count']);
    }

    /**
     * The counter never goes past the packages the line had when the sheet was opened; fewer
     * left by then is the contract's "reduced".
     */
    protected function countFits(): bool
    {
        $count = self::number($this->count);

        if (is_int($count) && $count > $this->rowCount) {
            $this->addError('count', $this->rowShape === null
                ? trans_choice('There is only :count package.|There are only :count packages.', $this->rowCount, ['count' => $this->rowCount])
                : trans_choice('There is only :count :piece.|There are only :count :piece.', $this->rowCount, [
                    'count' => $this->rowCount,
                    'piece' => PieceName::noun($this->rowShape, $this->rowCount),
                ]));

            return false;
        }

        return true;
    }

    /**
     * @param  list<array{type: string, data: array<string, mixed>}>  $operations
     * @param  array<string, string>  $fieldMap  Contract path => form field, for contract errors.
     * @param  array<string, string>  $reasonFields  Rejection reason => form field it is shown on.
     * @param  bool  $keepOpen  The sheet stays open on the line as it is now, whatever the outcome.
     */
    protected function apply(Household $household, array $operations, array $fieldMap, bool $keepOpenWhenRejected = false, array $reasonFields = [], bool $keepOpen = false): void
    {
        $this->resetErrorBag();

        try {
            $result = app(WebOperations::class)->apply($household, Auth::user(), $operations);
        } catch (ModelNotFoundException) {
            $this->gone(false);

            return;
        }

        if (! $result->valid()) {
            foreach (ContractErrorMap::toForm($result->errors(), $fieldMap) as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }

            return;
        }

        $problem = $result->firstProblem();
        $notice = OperationNotice::from($problem, $this->rowShape === null ? null : PieceName::plural($this->rowShape), $operations[0]['type'] ?? null);

        if ($notice !== null && $notice->type === 'error' && $keepOpenWhenRejected) {
            $field = $reasonFields[$problem['reason'] ?? ''] ?? null;

            if ($field === null) {
                $this->notice = $notice->toArray();
            } else {
                $this->addError($field, $notice->message);
            }

            return;
        }

        $this->notice = $notice?->toArray();
        $this->dispatch('pantry-changed');

        if ($keepOpen) {
            $this->follow();

            return;
        }

        $this->open = false;
    }

    /**
     * After a change that keeps the sheet open: the counter follows the line as it is now.
     */
    protected function follow(): void
    {
        [, $row] = $this->current();

        if ($row === null) {
            return;
        }

        $this->itemIds = $row->itemIds;
        $this->rowCount = $row->count;
        $this->rowShape = $row->countsPieces ? $row->shape : null;

        $count = self::number($this->count);

        if (is_int($count) && $count > $row->count) {
            $this->count = $row->count;
        }
    }

    /**
     * One whole pack of the line: the pieces per package of the product for a line of pieces
     * (1 when the product does not say), one package otherwise.
     */
    protected static function packStep(PantryRow $row): int
    {
        return $row->countsPieces ? max(1, (int) ($row->product->units_per_package ?? 1)) : 1;
    }

    /**
     * The line is no longer there (or the household is no longer visible): close and reload.
     */
    protected function gone(bool $tell): void
    {
        $this->open = false;
        $this->notice = $tell ? (new OperationNotice('warning', OperationNotice::message('item_closed')))->toArray() : null;
        $this->dispatch('pantry-changed');
    }

    /**
     * The household, the line of the sheet as it is now, and the pantry; the line is null (and
     * the sheet closed) when it is gone.
     *
     * @return array{0: ?Household, 1: ?PantryRow, 2: ?PantryData}
     */
    protected function current(): array
    {
        $household = $this->household();
        $pantry = $household === null ? null : app(PantryView::class)($household, Auth::user());
        $row = $pantry === null ? null : $this->findRow($pantry);

        if ($row === null) {
            $this->gone($pantry !== null);
        }

        return [$household, $row, $pantry];
    }

    protected function findRow(PantryData $pantry): ?PantryRow
    {
        if ($this->rowKey === null) {
            return null;
        }

        return $pantry->row($this->rowKey) ?? collect($pantry->rows())
            ->first(fn (PantryRow $row): bool => array_intersect($row->itemIds, $this->itemIds) !== []);
    }

    protected function household(): ?Household
    {
        try {
            return app(HouseholdFor::class)(Auth::user(), $this->householdId);
        } catch (ModelNotFoundException) {
            return null;
        }
    }

    protected function pantry(): ?PantryData
    {
        $household = $this->household();

        return $household === null ? null : app(PantryView::class)($household, Auth::user());
    }

    /**
     * The person's calendar day, as the pantry counts days.
     */
    protected function today(): string
    {
        try {
            return CarbonImmutable::now(Auth::user()->timezone ?: 'UTC')->toDateString();
        } catch (\Throwable) {
            return CarbonImmutable::now('UTC')->toDateString();
        }
    }

    /**
     * The oldest line of the destination identical to $row (same product, expiry and unit of
     * count, packages or pieces, neither opened), whose item the moved packages join.
     * Lines that count differently are never a target: the server rejects that move.
     */
    protected static function identicalIn(PantryData $pantry, PantryRow $row, string $placeId): ?string
    {
        if ($row->opened) {
            return null;
        }

        foreach ($pantry->places as $group) {
            if ($group['place']->getKey() !== $placeId) {
                continue;
            }

            foreach ($group['rows'] as $candidate) {
                if (! $candidate->opened
                    && $candidate->product->getKey() === $row->product->getKey()
                    && $candidate->expiryDate === $row->expiryDate
                    && $candidate->monthOnly === $row->monthOnly
                    && $candidate->countsPieces === $row->countsPieces) {
                    return $candidate->oldest()->getKey();
                }
            }
        }

        return null;
    }

    /**
     * A form value as the contract wants a whole number; anything else is passed on as typed,
     * so that the contract reports it on the field.
     */
    protected static function number(mixed $value): mixed
    {
        if ($value === null || is_int($value) || ! is_scalar($value)) {
            return $value;
        }

        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        return preg_match('/^-?\d+$/', $value) === 1 ? (int) $value : $value;
    }

    /**
     * Shapes a product can be given by hand, with their names; no shape keeps the one found on
     * Open Food Facts.
     *
     * @return array<string, string>
     */
    protected static function shapes(): array
    {
        return [
            'jar' => __('Jar'),
            'bottle' => __('Bottle'),
            'can' => __('Can'),
            'box' => __('Box'),
            'carton' => __('Carton'),
            'bag' => __('Bag'),
            'tray' => __('Tray'),
            'egg-carton' => __('Egg carton'),
            'generic' => __('Other'),
        ];
    }

    protected static function text(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    public function render()
    {
        $pantry = $this->open ? $this->pantry() : null;
        $row = $pantry === null ? null : $this->findRow($pantry);

        if ($this->open && $row === null) {
            $this->open = false;
        }

        $places = $row === null ? [] : array_values(array_filter(
            array_column($pantry->places, 'place'),
            fn ($place): bool => $place->getKey() !== $row->placeId,
        ));

        $placeName = $row === null ? null : collect($pantry->places)
            ->first(fn (array $group): bool => $group['place']->getKey() === $row->placeId)['place']->name ?? null;

        $units = $row === null ? 0 : (int) $row->product->units_per_package;

        return $this->view([
            'units' => $units,
            'canSplit' => $row !== null && ! $row->countsPieces && $units >= 2,
            'splitUnitsShown' => $this->confirmSplit && $this->splitUnits >= 2 ? $this->splitUnits : $units,
            'pieces' => $row === null ? null : PieceName::plural(
                filled($this->productShape) && array_key_exists($this->productShape, self::shapes()) ? $this->productShape : $row->shape
            ),
            'row' => $row,
            'packStep' => $row === null ? 1 : self::packStep($row),
            // The count as the pantry list says it: "16 jars", or "2 packs".
            'inPantry' => $row === null ? null : ($row->countsPieces
                ? PieceName::amount($row->shape, $row->count)
                : trans_choice(':count pack|:count packs', $row->count, ['count' => $row->count])),
            'places' => $places,
            'shapes' => self::shapes(),
            'details' => $row === null ? '' : implode(' · ', array_filter([
                $row->urgency->describe($row->expiryLabel),
                $row->quantity,
                $placeName,
            ], fn (?string $part): bool => filled($part))),
        ]);
    }
};
?>

<div class="comelo-item-sheet">
    @if ($notice !== null && ! $open)
        <div
            class="comelo-toast"
            wire:key="notice-{{ md5(json_encode($notice)) }}"
            x-data="{ shown: true }"
            x-show="shown"
            x-init="setTimeout(() => shown = false, 8000)"
            x-on:click="shown = false"
        >
            <x-comelo.notice :type="$notice['type']">{{ $notice['message'] }}</x-comelo.notice>
        </div>
    @endif

    @if ($row !== null)
        <x-comelo.sheet :title="$row->name" show="$wire.open" id="item-sheet" wire:key="item-sheet-{{ $rowKey }}">
            <p class="comelo-item-sheet__details">
                {{ $details }}
                @if ($row->opened && $row->openedOn)
                    <br>{{ __('Opened on :date', ['date' => \Carbon\Carbon::parse($row->openedOn)->isoFormat('ll')]) }}
                @endif
            </p>

            @if ($canSplit)
                <p class="comelo-item-sheet__details comelo-item-sheet__line" x-show="$wire.mode === 'actions'">
                    {{ __('Counts packs (of :count :pieces)', ['count' => $units, 'pieces' => $pieces]) }} ·
                    <button type="button" class="comelo-item-sheet__link comelo-focus" wire:click="askSplit" data-test="split">{{ __('Split into :pieces', ['pieces' => $pieces]) }}</button>
                </p>
            @endif

            @unless ($row->opened)
                <div class="comelo-stepper__row" data-test="correction" x-show="$wire.mode === 'actions'">
                    <span class="comelo-field__label comelo-stepper__label" aria-live="polite">{{ __('In pantry: :quantity', ['quantity' => $inPantry]) }}</span>
                    <div class="comelo-stepper__controls">
                        <x-comelo.button
                            class="comelo-stepper__step"
                            aria-label="{{ __('Remove one pack') }}"
                            title="{{ __('Remove one pack') }}"
                            data-test="remove-pack"
                            :disabled="$row->count <= $packStep"
                            wire:click="removePack"
                            wire:loading.attr="disabled"
                        >−</x-comelo.button>
                        <x-comelo.button
                            class="comelo-stepper__step"
                            aria-label="{{ __('Add one pack') }}"
                            title="{{ __('Add one pack') }}"
                            data-test="add-pack"
                            wire:click="addPack"
                            wire:loading.attr="disabled"
                        >+</x-comelo.button>
                    </div>
                </div>
            @endunless

            @if ($notice !== null && $open)
                <x-comelo.notice :type="$notice['type']">{{ $notice['message'] }}</x-comelo.notice>
            @endif

            @error(ContractErrorMap::GENERAL)
                <x-comelo.notice type="error">{{ $message }}</x-comelo.notice>
            @enderror

            @if ($rowCount > 1)
                <x-comelo.stepper
                    :label="$row->countsPieces ? Str::ucfirst($pieces) : __('Packs')"
                    name="count"
                    id="item-sheet-count"
                    :value="$count"
                    :min="1"
                    :max="$rowCount"
                    :hint="__('Out of :count', ['count' => $rowCount])"
                    :error="$errors->first('count')"
                    wire:model="count"
                    x-show="$wire.mode !== 'edit'"
                />
            @elseif ($errors->has('count'))
                <x-comelo.notice type="error">{{ $errors->first('count') }}</x-comelo.notice>
            @endif

            <div class="comelo-item-sheet__panel" data-panel="actions" x-show="$wire.mode === 'actions'">
                <div class="comelo-item-sheet__actions">
                    <x-comelo.button variant="primary" class="is-wide" wire:click="consume" :autofocus="$mode === 'actions'">{{ __('Used up') }}</x-comelo.button>
                    @unless ($row->opened)
                        <x-comelo.button wire:click="useSome">{{ __('Use some') }}</x-comelo.button>
                    @endunless
                    <x-comelo.button wire:click="askDiscard">{{ __('Thrown away') }}</x-comelo.button>
                    <x-comelo.button x-on:click="$wire.mode = 'move'; $nextTick(() => $focus.within($el.closest('.comelo-sheet').querySelector('[data-panel=move]')).first())">{{ __('Move') }}</x-comelo.button>
                    <x-comelo.button x-on:click="$wire.mode = 'edit'; $nextTick(() => $focus.within($el.closest('.comelo-sheet').querySelector('[data-panel=edit]')).first())">{{ __('Edit') }}</x-comelo.button>
                    <x-comelo.button wire:click="askRemove" @class(['is-wide' => ! $row->opened])>{{ __('Delete (added by mistake)') }}</x-comelo.button>
                </div>

                @unless ($row->opened)
                    <x-comelo.field
                        :label="__('Days it keeps once opened')"
                        name="openedShelfLifeDays"
                        id="item-sheet-opened-days"
                        type="number"
                        min="1"
                        inputmode="numeric"
                        :hint="__('Used by “Use some”; proposed from the last time.')"
                        :error="$errors->first('openedShelfLifeDays')"
                        wire:model="openedShelfLifeDays"
                    />
                @endunless
            </div>

            <div class="comelo-item-sheet__panel" data-panel="move" x-show="$wire.mode === 'move'" x-cloak>
                <h3 class="comelo-item-sheet__heading">{{ __('Move to') }}</h3>
                @if ($places === [])
                    <p class="comelo-item-sheet__details">{{ __('There is no other place.') }}</p>
                @else
                    <div class="comelo-item-sheet__actions">
                        @foreach ($places as $place)
                            <x-comelo.button wire:key="move-{{ $place->getKey() }}" wire:click="moveTo({{ Js::from($place->getKey()) }})" :autofocus="$mode === 'move' && $loop->first">{{ $place->name }}</x-comelo.button>
                        @endforeach
                    </div>
                @endif
                <x-comelo.button x-on:click="$wire.mode = 'actions'; $nextTick(() => $focus.within($el.closest('.comelo-sheet').querySelector('[data-panel=actions]')).first())">{{ __('Back') }}</x-comelo.button>
            </div>

            <div class="comelo-item-sheet__panel" data-panel="edit" x-show="$wire.mode === 'edit'" x-cloak>
                <form class="comelo-item-sheet__form" wire:submit="saveItem">
                    <h3 class="comelo-item-sheet__heading">{{ $row->countsPieces ? __('Dates') : __('This package') }}</h3>
                    <x-comelo.field
                        :label="__('Expiry date')"
                        name="expiryDate"
                        id="item-sheet-expiry"
                        type="date"
                        :error="$errors->first('expiryDate')"
                        wire:model="expiryDate"
                        :autofocus="$mode === 'edit'"
                    />
                    <label class="comelo-check">
                        <input type="checkbox" class="comelo-check__box comelo-focus" wire:model="expiryMonthOnly">
                        <span>{{ __('Only month and year') }}</span>
                    </label>
                    @error('expiryMonthOnly')
                        <p class="comelo-field__error">{{ $message }}</p>
                    @enderror
                    @if ($row->opened)
                        <x-comelo.field
                            :label="__('Opened on')"
                            name="openedOn"
                            id="item-sheet-opened-on"
                            type="date"
                            :error="$errors->first('openedOn')"
                            wire:model="openedOn"
                        />
                        <x-comelo.field
                            :label="__('Days it keeps once opened')"
                            name="itemOpenedShelfLifeDays"
                            id="item-sheet-item-opened-days"
                            type="number"
                            min="1"
                            inputmode="numeric"
                            :error="$errors->first('itemOpenedShelfLifeDays')"
                            wire:model="itemOpenedShelfLifeDays"
                        />
                    @endif
                    <x-comelo.button type="submit" variant="primary">{{ $row->countsPieces ? __('Save the dates') : __('Save the package') }}</x-comelo.button>
                </form>

                <form class="comelo-item-sheet__form" wire:submit="saveProduct">
                    <h3 class="comelo-item-sheet__heading">{{ __('The product') }}</h3>
                    <x-comelo.field :label="__('Name')" name="productName" id="item-sheet-name" :error="$errors->first('productName')" wire:model="productName" />
                    <x-comelo.field :label="__('Brand')" name="productBrand" id="item-sheet-brand" :error="$errors->first('productBrand')" wire:model="productBrand" />
                    <div @class(['comelo-field', 'has-error' => $errors->has('productShape')])>
                        <label for="item-sheet-shape" class="comelo-field__label">{{ __('Shape') }}</label>
                        <div class="comelo-field__well">
                            <select
                                id="item-sheet-shape"
                                name="productShape"
                                class="comelo-field__input comelo-field__input--select"
                                wire:model.live="productShape"
                                @error('productShape') aria-invalid="true" aria-describedby="item-sheet-shape-error" @enderror
                            >
                                <option value="">{{ __('As found on Open Food Facts') }}</option>
                                @foreach ($shapes as $shape => $shapeName)
                                    <option value="{{ $shape }}">{{ $shapeName }}</option>
                                @endforeach
                            </select>
                        </div>
                        @error('productShape')
                            <p id="item-sheet-shape-error" class="comelo-field__error">{{ $message }}</p>
                        @enderror
                    </div>
                    <x-comelo.field :label="__('Barcode')" name="productBarcode" id="item-sheet-barcode" inputmode="numeric" :error="$errors->first('productBarcode')" wire:model="productBarcode" />
                    <x-comelo.field
                        :label="__('Typical shelf life in days')"
                        name="productTypicalShelfLifeDays"
                        id="item-sheet-typical-days"
                        type="number"
                        min="1"
                        inputmode="numeric"
                        :error="$errors->first('productTypicalShelfLifeDays')"
                        wire:model="productTypicalShelfLifeDays"
                    />
                    <x-comelo.stepper
                        :label="__(':Pieces per pack', ['pieces' => $pieces])"
                        name="productUnitsPerPackage"
                        id="item-sheet-units"
                        :value="$productUnitsPerPackage"
                        :min="1"
                        :max="99"
                        :hint="__('Applies to what you add or split from now on; what is already in the pantry stays as it is.')"
                        :error="$errors->first('productUnitsPerPackage')"
                        wire:model="productUnitsPerPackage"
                    />
                    <x-comelo.button type="submit" variant="primary">{{ __('Save the product') }}</x-comelo.button>
                </form>

                <x-comelo.button x-on:click="$wire.mode = 'actions'; $nextTick(() => $focus.within($el.closest('.comelo-sheet').querySelector('[data-panel=actions]')).first())">{{ __('Back') }}</x-comelo.button>
            </div>

            <x-comelo.confirm-sheet
                id="item-sheet-confirm-discard"
                show="$wire.confirmDiscard"
                :title="__('Throw this product away?')"
                :message="$row->countsPieces
                    ? __('Throw away :amount of :name.', ['amount' => PieceName::amount($row->shape, is_numeric($count) ? max(1, (int) $count) : 1), 'name' => $row->name])
                    : trans_choice('Mark :count package of :name as thrown away.|Mark :count packages of :name as thrown away.', is_numeric($count) ? max(1, (int) $count) : 1, ['name' => $row->name])"
                :confirm-label="__('Throw away')"
                danger
                wire:click="discard"
                data-test="confirm-discard"
            />

            <x-comelo.confirm-sheet
                id="item-sheet-confirm-remove"
                show="$wire.confirmRemove"
                :title="__('Delete this product?')"
                :message="__('Delete :name only if you added it by mistake. This cannot be undone.', ['name' => $row->name])"
                :confirm-label="__('Delete')"
                danger
                wire:click="remove"
                data-test="confirm-remove"
            />

            @if ($canSplit)
                <x-comelo.confirm-sheet
                    id="item-sheet-confirm-split"
                    show="$wire.confirmSplit"
                    :title="__('Split into :pieces?', ['pieces' => $pieces])"
                    :message="$row->opened
                        ? __('The open package of :name becomes :count :pieces: 1 in use and :rest still closed.', ['name' => $row->name, 'count' => $splitUnitsShown, 'rest' => max(0, $splitUnitsShown - 1), 'pieces' => $pieces])
                        : __('Each package of :name becomes :count :pieces. This cannot be undone.', ['name' => $row->name, 'count' => $splitUnitsShown, 'pieces' => $pieces])"
                    :confirm-label="__('Split')"
                    wire:click="split"
                    data-test="confirm-split"
                />
            @endif
        </x-comelo.sheet>
    @endif
</div>
