<?php

namespace App\Filament\Resources\OffProducts;

use App\Domain\OpenFoodFacts\ForgetOffProduct;
use App\Domain\OpenFoodFacts\Lookup;
use App\Domain\OpenFoodFacts\OffCorrections;
use App\Domain\OpenFoodFacts\ReloadOffProduct;
use App\Domain\OpenFoodFacts\ReloadResult;
use App\Domain\PackagingShape;
use App\Filament\Resources\OffProducts\Pages\ListOffProducts;
use App\Filament\Resources\OffProducts\Pages\ViewOffProduct;
use App\Models\OffProduct;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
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

    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * @return array<string, string>
     */
    private static function fieldLabels(): array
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
                TextColumn::make('fetched_at')->label(__('Last checked'))->dateTime()->sortable(),
                IconColumn::make('corrected')->label(__('Corrected'))->boolean()
                    ->state(fn (OffProduct $record): bool => ($record->overrides ?? []) !== []),
                IconColumn::make('off_changed')->label(__('Open Food Facts changed'))->boolean()
                    ->state(fn (OffProduct $record): bool => $corrections->offChangedFields($record) !== []),
                IconColumn::make('ratified')->label(__('Ratified'))->boolean()
                    ->state(fn (OffProduct $record): bool => $record->reviewed_at !== null),
            ])
            ->defaultSort('fetched_at', 'desc')
            ->filters([
                Filter::make('found')->label(__('Found'))
                    ->query(fn (Builder $query): Builder => $query->where('found', true)),
                Filter::make('not_found')->label(__('Not found'))
                    ->query(fn (Builder $query): Builder => $query->where('found', false)),
                Filter::make('corrected')->label(__('Corrected'))
                    ->query(fn (Builder $query): Builder => $query->whereNotNull('overrides')),
                Filter::make('off_changed')->label(__('Open Food Facts changed'))
                    ->query(function (Builder $query) use ($corrections): Builder {
                        $codes = OffProduct::whereNotNull('overrides')->get()
                            ->filter(fn (OffProduct $product): bool => $corrections->offChangedFields($product) !== [])
                            ->modelKeys();

                        return $query->whereIn('barcode', $codes);
                    }),
                Filter::make('to_ratify')->label(__('To ratify'))
                    ->query(fn (Builder $query): Builder => $query->where('found', true)->whereNull('reviewed_at')),
            ])
            // Filters are pill buttons above the pad; a product's actions fold into one menu per row.
            ->filtersLayout(FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->recordActions([ActionGroup::make(self::recordActions())])
            ->toolbarActions([
                BulkActionGroup::make([self::forgetManyAction()]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $corrections = new OffCorrections;
        $sections = [];

        foreach (self::fieldLabels() as $field => $label) {
            $sections[] = Section::make($label)->schema([
                Grid::make(2)->schema([
                    TextEntry::make("off.{$field}")->label(__('Open Food Facts'))
                        ->state(fn (OffProduct $record): ?string => $corrections->offValue($record, $field))
                        ->placeholder('—'),
                    TextEntry::make("correction.{$field}")->label(__('Correction'))
                        ->state(fn (OffProduct $record): ?string => $record->overrides[$field]['value'] ?? null)
                        ->placeholder(fn (OffProduct $record): string => array_key_exists($field, $record->overrides ?? []) ? __('Kept empty') : '—'),
                ]),
            ])->visible(fn (OffProduct $record): bool => $record->found)->compact()
                // Marks the line for the theme: the Open Food Facts value is struck through when corrected.
                ->extraAttributes(fn (OffProduct $record): array => [
                    'class' => 'comelo-compare-line',
                    'data-corrected' => array_key_exists($field, $record->overrides ?? []) ? 'true' : 'false',
                    'data-off-changed' => in_array($field, $corrections->offChangedFields($record), true) ? 'true' : 'false',
                ]);
        }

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
            ...$sections,
        ]);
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
     * The actions of a product, in the list and on its page.
     *
     * @return list<Action>
     */
    public static function recordActions(bool $redirectAfterForget = false): array
    {
        return [
            self::reloadAction(),
            self::correctAction(),
            self::realignAction(),
            self::ratifyAction(),
            self::forgetAction($redirectAfterForget),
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
            ->schema([
                Select::make('field')->label(__('Field'))->options(self::fieldLabels())->required()->live(),
                TextInput::make('value')->label(__('Correct value'))
                    ->maxLength(fn (Get $get): int => OffCorrections::LENGTHS[$get('field')] ?? 150)
                    ->visible(fn (Get $get): bool => $get('field') !== 'shape' && ! $get('empty')),
                Select::make('shape')->label(__('Correct value'))
                    ->options(array_combine(PackagingShape::SHAPES, PackagingShape::SHAPES))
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
