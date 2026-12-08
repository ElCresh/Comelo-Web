<?php

namespace App\Filament\Pages;

use App\Domain\Admin\UnknownBarcodes;
use App\Filament\CountedLabel;
use App\Models\OffContribution;
use App\Models\OffProduct;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The barcodes that households have and Open Food Facts does not know, with the administrators'
 * decision on whether to send them. It shows no household or person: only counts and typed values.
 */
class OffContributions extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaperAirplane;

    protected static ?string $slug = 'off-contributions';

    protected static ?int $navigationSort = 2;

    public static function getNavigationLabel(): string
    {
        return __('To send to OFF');
    }

    /**
     * The codes still waiting for a choice, counted with one query.
     */
    public static function getNavigationBadge(): ?string
    {
        $pending = once(fn (): int => DB::query()->fromSub(UnknownBarcodes::query(UnknownBarcodes::PENDING), 'pending')->count());

        return $pending > 0 ? CountedLabel::number($pending) : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('Codes waiting for a choice');
    }

    public function getTitle(): string
    {
        return __('To send to Open Food Facts');
    }

    /**
     * @return array<string>
     */
    public function getPageClasses(): array
    {
        return ['admin-off-contributions'];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => UnknownBarcodes::query(null))
            ->columns([
                TextColumn::make('barcode')->label(__('Code'))->searchable(query: fn (Builder $query, string $search): Builder => $query->where('off_products.barcode', 'like', "%{$search}%"))
                    ->copyable(),
                TextColumn::make('household_count')->label(__('Households'))->extraCellAttributes(['data-label' => __('Households')])->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('household_count', $direction)),
                TextColumn::make('status')->label(__('Decision'))->badge()
                    ->state(fn (OffProduct $record): string => $record->status ?? UnknownBarcodes::PENDING)
                    ->formatStateUsing(fn (string $state): string => self::statusLabels()[$state] ?? $state),
            ])
            ->defaultSort('household_count', 'desc')
            ->filters([
                SelectFilter::make('status')->label(__('Decision'))->options(self::statusLabels())
                    ->query(fn (Builder $query, array $data): Builder => UnknownBarcodes::filterByStatus($query, $data['value'] ?? null)),
            ])
            ->recordActions([
                $this->valuesAction(),
                $this->decideAction(OffContribution::TO_SEND, 'to_send', __('To send'), Heroicon::OutlinedPaperAirplane),
                $this->decideAction(OffContribution::DISCARDED, 'discard', __('Discard'), Heroicon::OutlinedXMark),
                $this->resetAction(),
            ]);
    }

    /**
     * @return array<string, string>
     */
    private static function statusLabels(): array
    {
        return [
            UnknownBarcodes::PENDING => __('Pending'),
            OffContribution::TO_SEND => __('To send'),
            OffContribution::DISCARDED => __('Discarded'),
        ];
    }

    private function valuesAction(): Action
    {
        return Action::make('values')
            ->label(__('Typed values'))
            ->icon(Heroicon::OutlinedEye)
            ->modalHeading(fn (OffProduct $record): string => $record->barcode)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('Close'))
            ->modalContent(fn (OffProduct $record) => view('filament.admin.unknown-barcode-values', [
                'values' => UnknownBarcodes::values($record->barcode),
            ]));
    }

    private function decideAction(string $status, string $name, string $label, Heroicon $icon): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon($icon)
            ->color($status === OffContribution::TO_SEND ? 'success' : 'gray')
            ->visible(fn (OffProduct $record): bool => $record->status !== $status)
            ->schema([
                Textarea::make('note')->label(__('Note'))->maxLength(500),
            ])
            ->action(function (OffProduct $record, array $data) use ($status): void {
                /** @var User $admin */
                $admin = auth()->user();

                OffContribution::updateOrCreate(['barcode' => $record->barcode], [
                    'status' => $status,
                    'decided_by' => $admin->id,
                    'decided_at' => now(),
                    'note' => filled($data['note'] ?? null) ? $data['note'] : null,
                ]);

                Notification::make()->success()->title(__('Decision saved.'))->send();
            });
    }

    private function resetAction(): Action
    {
        return Action::make('reset')
            ->label(__('Reset decision'))
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->visible(fn (OffProduct $record): bool => $record->status !== null)
            ->action(function (OffProduct $record): void {
                OffContribution::whereKey($record->barcode)->delete();

                Notification::make()->success()->title(__('Decision reset.'))->send();
            });
    }
}
