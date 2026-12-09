<?php

use App\Domain\Households\HouseholdFor;
use App\Domain\PackageQuantity;
use App\Domain\PackagingShape;
use App\Domain\PieceName;
use App\Domain\Pantry\ContractErrorMap;
use App\Domain\Pantry\OperationNotice;
use App\Domain\Pantry\ProductSearch;
use App\Domain\Pantry\WebOperations;
use App\Models\Household;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public string $householdId;

    public bool $open = false;

    /**
     * search (the results of the field) or details (quantity, expiry and place of the choice).
     */
    #[Locked]
    public string $step = 'search';

    /**
     * What the last search found (ProductSearchResult as an array): the choice is taken from
     * here, never from the browser.
     */
    #[Locked]
    public array $found = [];

    /**
     * The product chosen: source catalog (product_id), barcode or off (a proposal from Open
     * Food Facts), or new (typed by hand, with the typed barcode if there was one).
     */
    #[Locked]
    public array $choice = [];

    /**
     * @var array{type: string, message: string}|null
     */
    #[Locked]
    public ?array $notice = null;

    // Form values are untyped: a tampered value reaches the contract and comes back as a field error.

    public $query = '';

    public $name = '';

    public $brand = '';

    public $shape = '';

    public $count = 1;

    /**
     * The second counter, pieces in each package (1 to 99): the catalogue product's when it is a
     * multipack, the proposal of Open Food Facts for a new product, else 1 once the link opens it.
     */
    public $unitsPerPackage = 1;

    /**
     * Whether the second counter is shown: a catalogue multipack, a new product with a proposal,
     * or the "Is it a multipack?" link; once open it stays open while the form is.
     */
    #[Locked]
    public bool $showUnits = false;

    /**
     * Whether the person changed the second counter: only then a catalogue product is updated.
     */
    #[Locked]
    public bool $unitsTouched = false;

    public $expiryDate = null;

    public $expiryMonthOnly = false;

    public $placeId = null;

    public function mount(string $householdId): void
    {
        $this->householdId = $householdId;
    }

    #[On('open-add-product')]
    public function openForm(): void
    {
        $this->resetErrorBag();
        $this->reset('step', 'found', 'choice', 'notice', 'query', 'name', 'brand', 'shape', 'count', 'unitsPerPackage', 'showUnits', 'unitsTouched', 'expiryDate', 'expiryMonthOnly', 'placeId');
        $this->open = true;
    }

    /**
     * While typing only the catalogue is searched; results of an earlier Open Food Facts search
     * no longer match the text and go away.
     */
    public function updatedQuery(): void
    {
        if (! is_string($this->query)) {
            $this->query = '';
        }

        $household = $this->household();

        $this->found = $household === null ? [] : (array) app(ProductSearch::class)->catalogue($household, $this->query);
    }

    /**
     * The "Search Open Food Facts" button or Enter: the typed barcode, or the name, on Open Food Facts.
     */
    public function searchExternal(): void
    {
        if (! is_string($this->query)) {
            $this->query = '';
        }

        $household = $this->household();

        $this->found = $household === null ? [] : (array) app(ProductSearch::class)->find($household, Auth::user(), $this->query);
    }

    /**
     * Takes a result of the last search: catalog, barcode or off, with its position.
     */
    public function choose(string $source, $index = 0): void
    {
        $index = is_numeric($index) ? (int) $index : -1;

        $choice = match ($source) {
            'catalog', 'off' => $this->found[$source][$index] ?? null,
            'barcode' => $index === 0 ? ($this->found['barcode'] ?? null) : null,
            default => null,
        };

        if (! is_array($choice)) {
            return;
        }

        $this->details(['source' => $source] + $choice, $choice['place_id'] ?? null);
    }

    /**
     * A product typed by hand: the search text is its name, or its barcode when it is one.
     */
    public function chooseNew(): void
    {
        $barcode = $this->found['typedBarcode'] ?? null;

        $query = is_string($this->query) ? trim($this->query) : '';
        $this->name = preg_match('/^\d+$/', $query) === 1 ? '' : $query;
        $this->brand = '';
        $this->details(['source' => 'new', 'barcode' => $barcode], null);
    }

    /**
     * The "Is it a multipack?" link: shows the second counter, from 1.
     */
    public function showMultipack(): void
    {
        if ($this->choice === [] || $this->showUnits) {
            return;
        }

        $this->showUnits = true;
        $this->unitsPerPackage = 1;
        $this->unitsTouched = true;
    }

    public function updatedUnitsPerPackage(): void
    {
        $this->unitsTouched = true;
    }

    public function back(): void
    {
        $this->resetErrorBag();
        $this->notice = null;
        $this->step = 'search';
    }

    /**
     * Sends the new package, after the product when it is not in the catalogue yet.
     */
    public function add(): void
    {
        $household = $this->household();

        if ($household === null) {
            $this->gone();

            return;
        }

        if ($this->choice === []) {
            return;
        }

        // The counter never goes past 1 to 99: anything else was not typed through it.
        $units = $this->units();

        if ($this->showUnits && (! is_int($units) || $units < 1 || $units > 99)) {
            $this->resetErrorBag();
            $this->notice = null;
            $this->addError('unitsPerPackage', __('From 1 to 99.'));

            return;
        }

        $operations = [];
        $productId = $this->choice['product_id'] ?? null;

        if ($this->choice['source'] !== 'catalog') {
            $productId = WebOperations::newId();
            $operations[] = ['type' => 'product.create', 'data' => ['product_id' => $productId] + $this->newProduct()];
        } elseif ($this->changesProductUnits()) {
            // Changed pieces apply to what is added from now on; the product is corrected first.
            $operations[] = ['type' => 'product.update', 'data' => ['product_id' => $productId, 'units_per_package' => $units]];
        }

        // A multipack is added as pieces: the packages of the counter times the pieces of each.
        $multipack = is_int($units) && $units >= 2;
        $count = self::number($this->count);

        $data = [
            'item_id' => WebOperations::newId(),
            'product_id' => $productId,
            'place_id' => self::text($this->placeId),
            'count' => $multipack && is_int($count) ? $count * $units : $count,
            'expiry_date' => self::text($this->expiryDate),
            'expiry_month_only' => self::flag($this->expiryMonthOnly),
        ];

        if ($multipack) {
            $data['counts_pieces'] = true;
        }

        $operations[] = ['type' => 'item.add', 'data' => $data];

        $this->apply($household, $operations);
    }

    /**
     * Fields of product.create: the proposal of Open Food Facts, or the form. The shape is sent
     * only when the person picked one: the shape found on Open Food Facts is not their choice and
     * reaches the product as off_shape, through the completion.
     *
     * @return array<string, mixed>
     */
    protected function newProduct(): array
    {
        $choice = $this->choice;

        if ($choice['source'] !== 'new') {
            return array_filter([
                'barcode' => $choice['barcode'] ?? null,
                'name' => $choice['name'] ?? null,
                'brand' => $choice['brand'] ?? null,
                'package_description' => $choice['quantity'] ?? null,
                'units_per_package' => $this->units(),
                'shape' => self::text($this->shape),
            ], fn ($value): bool => $value !== null);
        }

        $name = self::text($this->name);
        $barcode = $choice['barcode'] ?? null;

        return array_filter([
            'barcode' => $barcode,
            // An empty name is sent only when there is no barcode either, so the contract says it is needed.
            'name' => $name ?? ($barcode === null ? '' : null),
            'brand' => self::text($this->brand),
            'shape' => self::text($this->shape),
            'units_per_package' => $this->units(),
        ], fn ($value): bool => $value !== null);
    }

    /**
     * The pieces per package of the product being added: the second counter when it is shown,
     * else the catalogue's; null when not decided.
     */
    protected function units(): mixed
    {
        if ($this->showUnits) {
            return self::number($this->unitsPerPackage);
        }

        return ($this->choice['source'] ?? null) === 'catalog' ? ($this->choice['units_per_package'] ?? null) : null;
    }

    /**
     * Whether a catalogue product gets the pieces of the counter before the package is added:
     * when the link opened the counter, or when the person changed the product's number.
     */
    protected function changesProductUnits(): bool
    {
        if (! $this->showUnits || ($this->choice['source'] ?? null) !== 'catalog') {
            return false;
        }

        $productUnits = $this->choice['units_per_package'] ?? null;
        $openedByLink = ! (is_int($productUnits) && $productUnits >= 2);

        return $openedByLink || ($this->unitsTouched && $this->units() !== $productUnits);
    }

    /**
     * @param  list<array{type: string, data: array<string, mixed>}>  $operations
     */
    protected function apply(Household $household, array $operations): void
    {
        $this->resetErrorBag();
        $this->notice = null;

        try {
            $result = app(WebOperations::class)->apply($household, Auth::user(), $operations);
        } catch (ModelNotFoundException) {
            $this->gone();

            return;
        }

        if (! $result->valid()) {
            $last = count($operations) - 1;

            foreach ($operations as $index => $operation) {
                $fieldMap = $index === $last ? [
                    'data.count' => 'count',
                    'data.expiry_date' => 'expiryDate',
                    'data.expiry_month_only' => 'expiryMonthOnly',
                    // A month-only expiry without a date is reported on the whole data.
                    'data' => 'expiryDate',
                    'data.place_id' => 'placeId',
                ] : [
                    'data.name' => 'name',
                    'data.brand' => 'brand',
                    'data.shape' => 'shape',
                    'data.units_per_package' => 'unitsPerPackage',
                ];

                foreach (ContractErrorMap::toForm($result->errorsOf($index), $fieldMap) as $field => $messages) {
                    foreach ($messages as $message) {
                        $this->addError($field, $message);
                    }
                }
            }

            return;
        }

        $notice = OperationNotice::from($result->firstProblem());

        // Nothing was added: the form stays open with the reason.
        if ($notice !== null && $notice->type === 'error') {
            $this->notice = $notice->toArray();

            return;
        }

        $this->notice = $notice?->toArray();
        $this->open = false;
        $this->dispatch('pantry-changed');
    }

    /**
     * @param  array<string, mixed>  $choice
     */
    protected function details(array $choice, ?string $placeId): void
    {
        $this->resetErrorBag();
        $this->notice = null;
        $this->choice = $choice;
        $this->shape = '';
        $this->count = 1;
        $productUnits = $choice['units_per_package'] ?? null;
        $proposal = match ($choice['source']) {
            'catalog' => is_int($productUnits) && $productUnits >= 2 ? $productUnits : null,
            'barcode', 'off' => PackageQuantity::units($choice['quantity'] ?? null),
            default => null,
        };
        $this->showUnits = $proposal !== null;
        $this->unitsPerPackage = $proposal ?? 1;
        $this->unitsTouched = false;
        $this->expiryDate = null;
        $this->expiryMonthOnly = false;
        $this->placeId = $placeId ?? ($this->places()[0] ?? null)?->getKey();
        $this->step = 'details';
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
     * @return list<\App\Models\Place>
     */
    protected function places(): array
    {
        $household = $this->household();

        return $household === null ? [] : $household->places()
            ->orderBy('position')->orderBy('name')->orderBy('id')
            ->get(['id', 'name'])->all();
    }

    /**
     * Shapes a new product can be given; none lets Open Food Facts decide when it knows the barcode.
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

    /**
     * A form value as the contract wants a whole number; anything else is passed on as it is,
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
     * A checkbox value as a boolean; anything else is passed on for the contract.
     */
    protected static function flag(mixed $value): mixed
    {
        return match (true) {
            in_array($value, [true, 1, '1', 'true', 'on'], true) => true,
            in_array($value, [false, null, 0, '0', '', 'false'], true) => false,
            default => $value,
        };
    }

    /**
     * One line under a result: brand and quantity.
     *
     * @param  array<string, mixed>  $product
     */
    protected static function describe(array $product): string
    {
        return implode(' · ', array_filter([$product['brand'] ?? null, $product['quantity'] ?? null], fn ($part): bool => filled($part)));
    }

    /**
     * The shape the pieces are named after: the one picked in the form, else the product's.
     */
    protected function pieceShape(): string
    {
        return PackagingShape::resolve(
            is_string($this->shape) && $this->shape !== '' ? $this->shape : null,
            $this->choice['shape'] ?? null,
        );
    }

    /**
     * "Adds 8 jars of 125 g": what the counters add for a multipack, null for anything else.
     */
    protected function total(): ?string
    {
        $units = $this->units();
        $count = self::number($this->count);

        if ($this->choice === [] || ! $this->showUnits || ! is_int($units) || $units < 2 || $units > 99 || ! is_int($count) || $count < 1) {
            return null;
        }

        return __('Adds :amount', [
            'amount' => PieceName::amountOf($this->pieceShape(), $count * $units, PackageQuantity::unitQuantity($this->choice['quantity'] ?? null)),
        ]);
    }

    public function render()
    {
        $places = $this->open ? $this->places() : [];

        // The results with their line of details, for the list.
        $found = $this->found;
        foreach (['catalog', 'off'] as $source) {
            $found[$source] = array_map(fn (array $product): array => $product + ['meta' => self::describe($product)], $found[$source] ?? []);
        }
        if (is_array($found['barcode'] ?? null)) {
            $found['barcode'] += ['meta' => self::describe($found['barcode'])];
        }

        return $this->view([
            'total' => $this->total(),
            'unitsLabel' => $this->choice === [] ? '' : __(':pieces in each', ['pieces' => Str::ucfirst(PieceName::plural($this->pieceShape()))]),
            'results' => $found,
            'places' => $places,
            'shapes' => self::shapes(),
            'searched' => is_string($this->query) && trim($this->query) !== '',
            'offTooShort' => is_string($this->query) && mb_strlen(trim($this->query)) < ProductSearch::OFF_MIN_LENGTH,
            // Open Food Facts is asked only on request: for a typed barcode, or a name of 3 letters or more.
            'canSearchExternal' => ! ($this->found['external'] ?? false) && is_string($this->query) && (
                ($this->found['typedBarcode'] ?? null) !== null
                || (mb_strlen(trim($this->query)) >= ProductSearch::OFF_MIN_LENGTH && preg_match('/^\d+$/', trim($this->query)) !== 1)
            ),
            'chosenName' => $this->choice === [] ? '' : (($this->choice['name'] ?? null) ?? ($this->choice['barcode'] ?? '')),
            'chosenDetails' => $this->choice === [] ? '' : self::describe($this->choice),
            'barcodeMessage' => match ($this->found['barcodeProblem'] ?? null) {
                'not_found' => __('Open Food Facts does not know this barcode.'),
                'restricted' => __('This is an in-store code: it cannot be used as a product barcode.'),
                'limited' => __('Too many barcode searches: try again in a minute.'),
                'unavailable' => __('Open Food Facts cannot be reached right now: the barcode was not searched.'),
                default => null,
            },
        ]);
    }
};
?>

<div class="comelo-add-product">
    @if ($notice !== null && ! $open)
        <div
            class="comelo-toast"
            wire:key="add-notice-{{ md5(json_encode($notice)) }}"
            x-data="{ shown: true }"
            x-show="shown"
            x-init="setTimeout(() => shown = false, 8000)"
            x-on:click="shown = false"
        >
            <x-comelo.notice :type="$notice['type']">{{ $notice['message'] }}</x-comelo.notice>
        </div>
    @endif

    @if ($open)
        <x-comelo.sheet :title="__('Add product')" show="$wire.open" id="add-product" wire:key="add-product-{{ $step }}">
            @if ($places === [])
                <x-comelo.notice type="info">{{ __('There is no place to put it yet: add a place first.') }}</x-comelo.notice>
            @elseif ($step === 'search')
                <x-comelo.field
                    :label="__('Name or barcode')"
                    name="query"
                    id="add-product-query"
                    type="search"
                    autocomplete="off"
                    :hint="__('Your products appear as you type; press Enter to search Open Food Facts too.')"
                    wire:model.live.debounce.250ms="query"
                    wire:keydown.enter.prevent="searchExternal"
                    autofocus
                    x-init="$el.focus()"
                />

                <div class="comelo-add-product__results" aria-live="polite">
                    @if (($results['catalog'] ?? []) !== [])
                        <h3 class="comelo-add-product__group">{{ __('Your products') }}</h3>
                        <ul class="comelo-add-product__list">
                            @foreach ($results['catalog'] as $index => $product)
                                <li wire:key="catalog-{{ $product['product_id'] }}">
                                    <button type="button" class="comelo-add-product__result comelo-focus" wire:click="choose('catalog', {{ $index }})">
                                        <span class="comelo-add-product__name">{{ $product['name'] }}</span>
                                        <span class="comelo-add-product__meta">{{ $product['meta'] }}</span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    @if (($results['barcode'] ?? null) !== null)
                        <h3 class="comelo-add-product__group">{{ __('Barcode :code', ['code' => $results['barcode']['barcode']]) }}</h3>
                        <ul class="comelo-add-product__list">
                            <li wire:key="barcode-{{ $results['barcode']['barcode'] }}">
                                <button type="button" class="comelo-add-product__result comelo-focus" wire:click="choose('barcode', 0)">
                                    <span class="comelo-add-product__name">{{ $results['barcode']['name'] ?? $results['barcode']['barcode'] }}</span>
                                    <span class="comelo-add-product__meta">{{ $results['barcode']['meta'] }}</span>
                                </button>
                            </li>
                        </ul>
                        <x-comelo.off-source />
                    @elseif ($barcodeMessage !== null)
                        <p class="comelo-add-product__line">{{ $barcodeMessage }}</p>
                    @endif

                    @if (($results['off'] ?? []) !== [])
                        <h3 class="comelo-add-product__group">{{ __('On Open Food Facts') }}</h3>
                        <x-comelo.off-source />
                        <ul class="comelo-add-product__list">
                            @foreach ($results['off'] as $index => $product)
                                <li wire:key="off-{{ $product['barcode'] }}">
                                    <button type="button" class="comelo-add-product__result comelo-focus" wire:click="choose('off', {{ $index }})">
                                        <span class="comelo-add-product__name">{{ $product['name'] }}</span>
                                        <span class="comelo-add-product__meta">{{ $product['meta'] }}</span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @elseif ($results['offUnavailable'] ?? false)
                        <p class="comelo-add-product__line">{{ __('Open Food Facts cannot be searched right now: only your products are shown.') }}</p>
                    @elseif (($results['external'] ?? false) && ($results['typedBarcode'] ?? null) === null)
                        <p class="comelo-add-product__line">{{ __('Nothing found on Open Food Facts.') }}</p>
                    @elseif ($canSearchExternal)
                        <x-comelo.button wire:click="searchExternal">{{ __('Search Open Food Facts') }}</x-comelo.button>
                    @elseif ($searched && $offTooShort && ($results['typedBarcode'] ?? null) === null)
                        <p class="comelo-add-product__line">{{ __('Type at least 3 letters to search Open Food Facts too.') }}</p>
                    @endif

                    <x-comelo.button class="comelo-add-product__new" wire:click="chooseNew">{{ __('New product') }}</x-comelo.button>
                </div>
            @else
                <form class="comelo-item-sheet__form" wire:submit="add">
                    <p class="comelo-add-product__chosen">
                        <span class="comelo-add-product__name">{{ $choice['source'] === 'new' ? __('New product') : $chosenName }}</span>
                        @if ($chosenDetails !== '')
                            <span class="comelo-add-product__meta">{{ $chosenDetails }}</span>
                        @endif
                    </p>

                    @if ($notice !== null)
                        <x-comelo.notice :type="$notice['type']">{{ $notice['message'] }}</x-comelo.notice>
                    @endif

                    @error(ContractErrorMap::GENERAL)
                        <x-comelo.notice type="error">{{ $message }}</x-comelo.notice>
                    @enderror

                    @if ($choice['source'] === 'new')
                        <x-comelo.field :label="__('Name')" name="name" id="add-product-name" :error="$errors->first('name')" wire:model="name" autofocus x-init="$el.focus()" />
                        @if (($choice['barcode'] ?? null) !== null)
                            <p class="comelo-item-sheet__details">{{ __('Barcode :code', ['code' => $choice['barcode']]) }}</p>
                        @endif
                        <x-comelo.field :label="__('Brand')" name="brand" id="add-product-brand" :error="$errors->first('brand')" wire:model="brand" />
                    @endif

                    @if ($choice['source'] !== 'catalog')
                        <div @class(['comelo-field', 'has-error' => $errors->has('shape')])>
                            <label for="add-product-shape" class="comelo-field__label">{{ __('Shape') }}</label>
                            <div class="comelo-field__well">
                                <select id="add-product-shape" name="shape" class="comelo-field__input comelo-field__input--select" wire:model.live="shape">
                                    <option value="">{{ ($choice['barcode'] ?? null) === null ? __('Other') : __('As found on Open Food Facts') }}</option>
                                    @foreach ($shapes as $value => $shapeName)
                                        @continue(($choice['barcode'] ?? null) === null && $value === 'generic')
                                        <option value="{{ $value }}">{{ $shapeName }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @error('shape')
                                <p class="comelo-field__error">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif

                    <x-comelo.stepper
                        :label="$showUnits ? __('Packs') : __('How many packs')"
                        name="count"
                        id="add-product-count"
                        :value="$count"
                        :min="1"
                        :error="$errors->first('count')"
                        wire:model.live.debounce.400ms="count"
                        data-test="add-count"
                        :autofocus="$choice['source'] !== 'new'"
                        :x-init="$choice['source'] !== 'new' ? '$el.focus()' : null"
                    />
                    @if ($showUnits)
                        <x-comelo.stepper
                            :label="$unitsLabel"
                            name="unitsPerPackage"
                            id="add-product-units"
                            :value="$unitsPerPackage"
                            :min="1"
                            :max="99"
                            :error="$errors->first('unitsPerPackage')"
                            wire:model.live.debounce.400ms="unitsPerPackage"
                            data-test="add-units"
                        />
                    @else
                        <button type="button" class="comelo-add-product__multipack comelo-focus" data-test="add-multipack" wire:click="showMultipack">{{ __('Is it a multipack?') }}</button>
                    @endif
                    <div aria-live="polite" data-test="add-total-live">
                        @if ($total !== null)
                            <p class="comelo-add-product__total" data-test="add-total">{{ $total }}</p>
                        @endif
                    </div>
                    <x-comelo.field
                        :label="__('Expiry date')"
                        name="expiryDate"
                        id="add-product-expiry"
                        type="date"
                        :hint="__('Leave it empty if it does not expire.')"
                        :error="$errors->first('expiryDate')"
                        wire:model="expiryDate"
                    />
                    <label class="comelo-check">
                        <input type="checkbox" class="comelo-check__box comelo-focus" wire:model="expiryMonthOnly">
                        <span>{{ __('Only month and year') }}</span>
                    </label>
                    @error('expiryMonthOnly')
                        <p class="comelo-field__error">{{ $message }}</p>
                    @enderror
                    <div @class(['comelo-field', 'has-error' => $errors->has('placeId')])>
                        <label for="add-product-place" class="comelo-field__label">{{ __('Place') }}</label>
                        <div class="comelo-field__well">
                            <select id="add-product-place" name="placeId" class="comelo-field__input comelo-field__input--select" wire:model="placeId">
                                @foreach ($places as $place)
                                    <option value="{{ $place->getKey() }}" wire:key="place-{{ $place->getKey() }}">{{ $place->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        @error('placeId')
                            <p class="comelo-field__error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="comelo-item-sheet__actions">
                        <x-comelo.button wire:click="back">{{ __('Back') }}</x-comelo.button>
                        <x-comelo.button type="submit" variant="primary">{{ __('Add') }}</x-comelo.button>
                    </div>
                </form>
            @endif
        </x-comelo.sheet>
    @endif
</div>
