<?php

namespace App\Filament\Resources\OffProducts;

use App\Domain\OpenFoodFacts\ForgetOffProduct;
use App\Domain\OpenFoodFacts\Lookup;
use App\Domain\OpenFoodFacts\OffCorrections;
use App\Domain\OpenFoodFacts\PropagateOffProducts;
use App\Domain\OpenFoodFacts\ReloadOffProduct;
use App\Domain\OpenFoodFacts\ReloadResult;
use App\Domain\PackagingShape;
use App\Filament\CountedLabel;
use App\Filament\Pages\ChangesFromOff;
use App\Filament\Resources\OffProducts\Pages\ListOffProducts;
use App\Filament\Resources\OffProducts\Pages\ViewOffProduct;
use App\Models\OffProduct;
use App\Models\OffProductChange;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

/**
 * The products cached from Open Food Facts: what they said, what the administrators corrected,
 * and the actions that keep the cache honest. It lists no household data.
 */
class OffProductResource extends Resource
{
    protected static ?string $model = OffProduct::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static ?string $slug = 'off-products';

    protected static ?int $navigationSort = 1;

    // Sentence case, like the rest of the interface.
    protected static bool $hasTitleCaseModelLabel = false;

    public static function getModelLabel(): string
    {
        return __('Open Food Facts product');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Open Food Facts products');
    }

    public static function getNavigationLabel(): string
    {
        return __('OFF products');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * @return array<string, string>
     */
    public static function fieldLabels(): array
    {
        return [
            'product_name_it' => __('Name (Italian)'),
            'product_name_en' => __('Name (English)'),
            'product_name_es' => __('Name (Spanish)'),
            'product_name' => __('Name (main language)'),
            'brands' => __('Brand'),
            'quantity' => __('Quantity'),
            'shape' => __('Shape'),
        ];
    }

    public static function table(Table $table): Table
    {
        $corrections = new OffCorrections;

        return $table
            ->columns([
                TextColumn::make('barcode')->label(__('Code'))->searchable()->sortable()->copyable(),
                TextColumn::make('name')->label(__('Name'))
                    ->state(fn (OffProduct $record): ?string => Lookup::fields($record)['name'])
                    ->searchable(query: fn (Builder $query, string $search): Builder => self::searchIn($query, $search, ['product_name_it', 'product_name_en', 'product_name_es', 'product_name'])),
                TextColumn::make('brand')->label(__('Brand'))
                    ->state(fn (OffProduct $record): ?string => Lookup::fields($record)['brand'])
                    ->searchable(query: fn (Builder $query, string $search): Builder => self::searchIn($query, $search, ['brands'])),
                TextColumn::make('quantity')->label(__('Quantity'))
                    ->state(fn (OffProduct $record): ?string => Lookup::fields($record)['quantity']),
                IconColumn::make('found')->label(__('Found'))->boolean()->sortable(),
                TextColumn::make('fetched_at')->label(__('Last checked'))->dateTime('j M, H:i')->dateTimeTooltip()->sortable(),
                // Stamped labels: only "OFF changed" is in an urgent colour.
                TextColumn::make('marks')->label(__('Marks'))->badge()
                    ->state(fn (OffProduct $record): array => self::marks($record, $corrections))
                    ->formatStateUsing(fn (string $state): string => self::markLabels()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'off_changed' => 'danger',
                        'ratified' => 'info',
                        default => 'gray',
                    }),
            ])
            ->defaultSort('fetched_at', 'desc')
            ->filters([
                Filter::make('found')->label(fn (): HtmlString => self::pill(__('Found'), 'found'))->indicator(__('Found'))
                    ->query(fn (Builder $query): Builder => self::filterQuery($query, 'found')),
                Filter::make('not_found')->label(fn (): HtmlString => self::pill(__('Not found'), 'not_found'))->indicator(__('Not found'))
                    ->query(fn (Builder $query): Builder => self::filterQuery($query, 'not_found')),
                Filter::make('corrected')->label(fn (): HtmlString => self::pill(__('Corrected'), 'corrected'))->indicator(__('Corrected'))
                    ->query(fn (Builder $query): Builder => self::filterQuery($query, 'corrected')),
                Filter::make('off_changed')->label(fn (): HtmlString => self::pill(__('OFF changed'), 'off_changed'))->indicator(__('OFF changed'))
                    ->query(fn (Builder $query): Builder => self::filterQuery($query, 'off_changed')),
                Filter::make('to_ratify')->label(fn (): HtmlString => self::pill(__('To ratify'), 'to_ratify'))->indicator(__('To ratify'))
                    ->query(fn (Builder $query): Builder => self::filterQuery($query, 'to_ratify')),
            ])
            // Filters are pill buttons above the pad, each with its count.
            ->filtersLayout(FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->recordActions(self::recordActions())
            ->toolbarActions([
                BulkActionGroup::make([self::forgetManyAction()]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Product'))->schema([
                TextEntry::make('barcode')->label(__('Code'))->copyable(),
                TextEntry::make('found')->label(__('Found'))->formatStateUsing(fn (bool $state): string => $state ? __('Yes') : __('No')),
                TextEntry::make('fetched_at')->label(__('Last checked'))->dateTime(),
                TextEntry::make('reviewed_at')->label(__('Ratified'))->dateTime()->placeholder('—'),
                TextEntry::make('link')->label(__('Open Food Facts'))
                    ->state(fn (OffProduct $record): string => self::offUrl($record))
                    ->url(fn (OffProduct $record): string => self::offUrl($record), shouldOpenInNewTab: true),
            ])->columns(2),
            // The correctable fields on a ruled pad: the Open Food Facts value and the correction.
            View::make('filament.admin.off-compare')
                ->viewData(fn (OffProduct $record): array => ['lines' => self::compareLines($record)])
                ->visible(fn (OffProduct $record): bool => $record->found),
            Section::make(__('History'))->schema([
                View::make('filament.admin.off-history')
                    ->viewData(fn (OffProduct $record): array => [
                        'changes' => OffProductChange::where('barcode', $record->barcode)->orderByDesc('recorded_at')->orderByDesc('id')->limit(50)->get(),
                        'fields' => self::fieldLabels(),
                        'sources' => ChangesFromOff::sourceLabels(),
                    ]),
            ]),
        ]);
    }

    /**
     * One line per correctable field, for the product's page.
     *
     * @return list<array{field: string, label: string, off: ?string, corrected: bool, correction: ?string, changed: bool, offWhenCorrected: ?string}>
     */
    public static function compareLines(OffProduct $record): array
    {
        $corrections = new OffCorrections;
        $changed = $corrections->offChangedFields($record);
        $lines = [];

        foreach (self::fieldLabels() as $field => $label) {
            $override = $record->overrides[$field] ?? null;
            // Shapes are stored as contract values ("tray") and shown by their name.
            $show = fn (?string $value): ?string => $field === 'shape' ? PackagingShape::label($value) : $value;
            $lines[] = [
                'field' => $field,
                'label' => $label,
                'off' => $show($corrections->offValue($record, $field)),
                'corrected' => is_array($override),
                'correction' => $show($override['value'] ?? null),
                'changed' => in_array($field, $changed, true),
                'offWhenCorrected' => $show($override['off_value'] ?? null),
            ];
        }

        return $lines;
    }

    /**
     * @return array<string, string>
     */
    public static function markLabels(): array
    {
        return [
            'corrected' => __('Corrected'),
            'off_changed' => __('OFF changed'),
            'ratified' => __('Ratified'),
        ];
    }

    /**
     * @return list<string>
     */
    private static function marks(OffProduct $record, OffCorrections $corrections): array
    {
        return array_keys(array_filter([
            'corrected' => ($record->overrides ?? []) !== [],
            'off_changed' => $corrections->offChangedFields($record) !== [],
            'ratified' => $record->reviewed_at !== null,
        ]));
    }

    /**
     * Limits the query to one of the filters of the list.
     */
    public static function filterQuery(Builder $query, string $filter): Builder
    {
        return match ($filter) {
            'found' => $query->where('found', true),
            'not_found' => $query->where('found', false),
            'corrected' => $query->whereNotNull('overrides'),
            'off_changed' => $query->whereIn('barcode', self::offChangedCodes()),
            'to_ratify' => $query->where('found', true)->whereNull('reviewed_at'),
        };
    }

    /**
     * The number of cached products in a filter: one query per filter and request.
     */
    public static function filterCount(string $filter): int
    {
        return once(fn (): int => self::filterQuery(OffProduct::query(), $filter)->count());
    }

    /**
     * The codes whose Open Food Facts value changed after a correction, read once per request.
     *
     * @return list<string>
     */
    private static function offChangedCodes(): array
    {
        return once(function (): array {
            $corrections = new OffCorrections;

            return OffProduct::whereNotNull('overrides')->get()
                ->filter(fn (OffProduct $product): bool => $corrections->offChangedFields($product) !== [])
                ->modelKeys();
        });
    }

    private static function pill(string $label, string $filter): HtmlString
    {
        return CountedLabel::make($label, self::filterCount($filter));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOffProducts::route('/'),
            'view' => ViewOffProduct::route('/{record}'),
        ];
    }

    private static function offUrl(OffProduct $product): string
    {
        return 'https://world.openfoodfacts.org/product/'.$product->barcode;
    }

    /**
     * Rows whose Open Food Facts value or correction of one of the fields contains the text.
     *
     * @param  list<string>  $fields
     */
    private static function searchIn(Builder $query, string $search, array $fields): Builder
    {
        $grammar = $query->getQuery()->getGrammar();
        $pattern = '%'.mb_strtolower($search).'%';

        // The JSON text is lowered on both sides: MySQL compares it with a binary collation.
        return $query->where(function (Builder $query) use ($grammar, $pattern, $fields): void {
            foreach ($fields as $field) {
                foreach (["data->{$field}", "overrides->{$field}->value"] as $path) {
                    $query->orWhereRaw('lower('.$grammar->wrap($path).') like ?', [$pattern]);
                }
            }
        });
    }

    /**
     * The actions of a product in a row of the list, with short labels. The row shows them as
     * small icon buttons, so the label is also the tooltip.
     *
     * @return list<Action>
     */
    public static function recordActions(): array
    {
        return array_map(
            fn (Action $action): Action => $action->tooltip(fn (Action $action): string => $action->getLabel()),
            [
                self::reloadAction()->label(__('Reload')),
                self::correctAction(),
                self::realignAction()->label(__('Realign')),
                self::ratifyAction(),
                self::forgetAction(redirect: false)->label(__('Clear cache')),
            ],
        );
    }

    /**
     * The actions on a product's page, the correction first, as on the approved mockup.
     *
     * @return list<Action>
     */
    public static function pageActions(): array
    {
        return [
            self::correctAction()->label(__('Correct…'))->extraAttributes(['class' => 'comelo-action-main']),
            self::ratifyAction(),
            self::realignAction(),
            self::reloadAction(),
            self::forgetAction(redirect: true),
        ];
    }

    private static function reloadAction(): Action
    {
        return Action::make('reload')
            ->label(__('Reload from Open Food Facts'))
            ->icon(Heroicon::OutlinedArrowPath)
            ->visible(fn (OffProduct $record): bool => $record->found)
            ->action(function (OffProduct $record, ReloadOffProduct $reload): void {
                match ($reload($record)) {
                    ReloadResult::Updated => Notification::make()->success()->title(__('Updated from Open Food Facts.'))->send(),
                    ReloadResult::NotFound => Notification::make()->warning()->title(__('Open Food Facts no longer has this product: nothing changed.'))->send(),
                    ReloadResult::Unavailable => Notification::make()->danger()->title(__('Open Food Facts did not answer: nothing changed.'))->send(),
                };
            });
    }

    private static function correctAction(): Action
    {
        return Action::make('correct')
            ->label(__('Correct'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->visible(fn (OffProduct $record): bool => $record->found)
            // A line of the product's page opens the form on its own field.
            ->fillForm(fn (array $arguments): array => ['field' => $arguments['field'] ?? null])
            ->modalDescription(function (OffProduct $record): ?string {
                $households = PropagateOffProducts::householdsWith($record->barcode);

                return $households > 0 ? __('This will also reach the :count households that have not changed it.', ['count' => $households]) : null;
            })
            ->schema([
                Select::make('field')->label(__('Field'))->options(self::fieldLabels())->required()->live(),
                TextInput::make('value')->label(__('Correct value'))
                    ->maxLength(fn (Get $get): int => OffCorrections::LENGTHS[$get('field')] ?? 150)
                    ->visible(fn (Get $get): bool => $get('field') !== 'shape' && ! $get('empty')),
                Select::make('shape')->label(__('Correct value'))
                    ->options(PackagingShape::labels())
                    ->visible(fn (Get $get): bool => $get('field') === 'shape' && ! $get('empty')),
                Toggle::make('empty')->label(__('Keep this field empty'))->live(),
            ])
            ->action(function (OffProduct $record, array $data, OffCorrections $corrections): void {
                $value = ($data['empty'] ?? false) ? null : ($data['field'] === 'shape' ? ($data['shape'] ?? null) : ($data['value'] ?? null));

                try {
                    if ($value === null && ! ($data['empty'] ?? false)) {
                        throw new InvalidArgumentException('A value is needed.');
                    }
                    $corrections->correct($record, $data['field'], $value, self::admin());
                } catch (InvalidArgumentException) {
                    Notification::make()->danger()->title(__('That value cannot be used for this field.'))->send();

                    return;
                }

                Notification::make()->success()->title(__('Correction saved.'))->send();
            });
    }

    private static function realignAction(): Action
    {
        return Action::make('realign')
            ->label(__('Realign to Open Food Facts'))
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->visible(fn (OffProduct $record): bool => ($record->overrides ?? []) !== [])
            ->fillForm(fn (array $arguments): array => ['field' => $arguments['field'] ?? null])
            ->schema([
                Select::make('field')->label(__('Field'))
                    ->options(fn (OffProduct $record): array => array_intersect_key(self::fieldLabels(), $record->overrides ?? []))
                    ->placeholder(__('All fields')),
            ])
            ->action(function (OffProduct $record, array $data, OffCorrections $corrections): void {
                $corrections->realign($record, $data['field'] ?? null);

                Notification::make()->success()->title(__('Realigned to Open Food Facts.'))->send();
            });
    }

    private static function ratifyAction(): Action
    {
        return Action::make('ratify')
            ->label(__('Ratify'))
            ->icon(Heroicon::OutlinedCheckBadge)
            ->visible(fn (OffProduct $record): bool => $record->found)
            ->action(function (OffProduct $record, OffCorrections $corrections): void {
                $corrections->ratify($record, self::admin());

                Notification::make()->success()->title(__('Ratified.'))->send();
            });
    }

    private static function forgetAction(bool $redirect): Action
    {
        $action = Action::make('forget')
            ->label(__('Clear from cache'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->requiresConfirmation(fn (OffProduct $record): bool => $record->found)
            ->modalDescription(__('The corrections and the ratification of this product are lost, and the next search asks Open Food Facts again.'))
            ->action(function (OffProduct $record, ForgetOffProduct $forget): void {
                $forget($record->barcode);

                Notification::make()->success()->title(__('Cleared from the cache.'))->send();
            });

        return $redirect ? $action->successRedirectUrl(fn (): string => self::getUrl('index')) : $action;
    }

    private static function forgetManyAction(): BulkAction
    {
        return BulkAction::make('forgetMany')
            ->label(__('Clear from cache'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription(__('The corrections and the ratification of the products that were found are lost, and the next search asks Open Food Facts again.'))
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records, ForgetOffProduct $forget): void {
                foreach ($records as $record) {
                    $forget($record->barcode);
                }

                Notification::make()->success()->title(__('Cleared from the cache.'))->send();
            });
    }

    private static function admin(): User
    {
        /** @var User */
        return auth()->user();
    }
}
