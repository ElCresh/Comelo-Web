<?php

namespace App\Filament\Pages;

use App\Filament\Resources\OffProducts\OffProductResource;
use App\Models\OffDeltaImport;
use App\Models\OffProductChange;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The changes that Open Food Facts made to the cached products, newest first, with the latest
 * daily files that were read. It shows typed product values only: no household or person.
 */
class ChangesFromOff extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?string $slug = 'off-changes';

    protected static ?int $navigationSort = 3;

    private const IMPORTS_SHOWN = 5;

    public static function getNavigationLabel(): string
    {
        return __('Changes from OFF');
    }

    public function getTitle(): string
    {
        return __('Changes from Open Food Facts');
    }

    /**
     * @return array<string>
     */
    public function getPageClasses(): array
    {
        return ['admin-off-changes'];
    }

    /**
     * @return array<string, string>
     */
    public static function sourceLabels(): array
    {
        return [
            'delta' => __('Daily file'),
            'reload' => __('Reload'),
            'found' => __('Found on OFF'),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.admin.off-imports')
                ->viewData(fn (): array => ['imports' => OffDeltaImport::orderByDesc('imported_at')->limit(self::IMPORTS_SHOWN)->get()]),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => OffProductChange::query())
            ->columns([
                TextColumn::make('recorded_at')->label(__('Date'))->dateTime('j M, H:i')->dateTimeTooltip()->sortable(),
                TextColumn::make('barcode')->label(__('Code'))->searchable()->copyable()
                    ->url(fn (OffProductChange $record): string => OffProductResource::getUrl('view', ['record' => $record->barcode])),
                TextColumn::make('field')->label(__('Field'))
                    ->formatStateUsing(fn (string $state): string => OffProductResource::fieldLabels()[$state] ?? $state),
                TextColumn::make('old_value')->label(__('Before'))->extraCellAttributes(['data-label' => __('Before')])->placeholder('— '.__('empty'))->wrap()->limit(80),
                TextColumn::make('new_value')->label(__('After'))->extraCellAttributes(['data-label' => __('After')])->placeholder('— '.__('empty'))->wrap()->limit(80),
                TextColumn::make('source')->label(__('Source'))->badge()->color('gray')
                    ->formatStateUsing(fn (string $state): string => self::sourceLabels()[$state] ?? $state),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('recorded_at')->orderByDesc('id'))
            ->filters([
                SelectFilter::make('field')->label(__('Field'))->options(OffProductResource::fieldLabels()),
                SelectFilter::make('source')->label(__('Source'))->options(self::sourceLabels()),
            ]);
    }
}
