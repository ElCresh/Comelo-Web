<?php

namespace App\Filament\Pages;

use App\Domain\Admin\UnknownBarcodes;
use App\Domain\OpenFoodFacts\Client;
use App\Domain\OpenFoodFacts\SendOffContribution;
use App\Filament\CountedLabel;
use App\Models\OffContribution;
use App\Models\OffProduct;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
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
 * decision on whether to send them, and the sending itself. It shows no household or person: only
 * counts and typed values. Nothing typed by a household reaches Open Food Facts without the review
 * form: only the values confirmed there are sent.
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

    public function getSubheading(): ?string
    {
        return OffContribution::canSend() ? null : __('Sending to Open Food Facts needs COMELO_OFF_WRITE_USER and COMELO_OFF_WRITE_PASSWORD in the server settings.');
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
            ->query(fn (): Builder => UnknownBarcodes::query($this->showsSent() ? UnknownBarcodes::SENT_FILTER : null))
            ->columns([
                TextColumn::make('barcode')->label(__('Code'))->searchable(query: fn (Builder $query, string $search): Builder => $query->where('off_products.barcode', 'like', "%{$search}%"))
                    ->copyable(),
                TextColumn::make('household_count')->label(__('Households'))->extraCellAttributes(['data-label' => __('Households')])->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('household_count', $direction)),
                TextColumn::make('status')->label(__('Decision'))->badge()
                    ->state(fn (OffProduct $record): string => $record->status ?? UnknownBarcodes::PENDING)
                    ->formatStateUsing(fn (string $state): string => self::statusLabels()[$state] ?? $state)
                    // A failed send says why; a sent one says which fields Open Food Facts ignored.
                    ->tooltip(fn (OffProduct $record): ?string => in_array($record->status, [OffContribution::FAILED, OffContribution::SENT], true)
                        ? OffContribution::find($record->barcode)?->error
                        : null),
            ])
            ->defaultSort('household_count', 'desc')
            ->filters([
                SelectFilter::make('status')->label(__('Decision'))->options(self::filterLabels())
                    // The sent codes change the table query itself: see showsSent().
                    ->query(fn (Builder $query, array $data): Builder => ($data['value'] ?? null) === UnknownBarcodes::SENT_FILTER
                        ? $query
                        : UnknownBarcodes::filterByStatus($query, $data['value'] ?? null)),
            ])
            ->recordActions([
                $this->valuesAction(),
                $this->sendAction('send', __('Send to OFF')),
                $this->sendAction('retry', __('Retry')),
                $this->sentValuesAction(),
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
            OffContribution::QUEUED => __('Queued'),
            OffContribution::SENT => __('Sent'),
            OffContribution::FAILED => __('Failed'),
            OffContribution::ALREADY_ON_OFF => __('Already on OFF'),
        ];
    }

    /**
     * The decisions of the filter: the sent codes are one choice, which also lists those that
     * Open Food Facts knows now.
     *
     * @return array<string, string>
     */
    private static function filterLabels(): array
    {
        $labels = self::statusLabels();
        unset($labels[OffContribution::SENT], $labels[OffContribution::ALREADY_ON_OFF]);

        return [...$labels, UnknownBarcodes::SENT_FILTER => __('comelo.admin.sent_filter')];
    }

    private function showsSent(): bool
    {
        return ($this->getTableFilterState('status')['value'] ?? null) === UnknownBarcodes::SENT_FILTER;
    }

    /**
     * @return array<string, string>
     */
    private static function nameLanguages(): array
    {
        $names = ['it' => __('Italian'), 'en' => __('English'), 'es' => __('Spanish')];

        return array_combine(Client::NAME_LANGUAGES, array_map(fn (string $code): string => $names[$code] ?? $code, Client::NAME_LANGUAGES));
    }

    /**
     * Whether the code can be sent again: after a failure, or when it has waited in the queue for
     * longer than any retry would (the queue was cleared or no worker ran).
     */
    private static function canRetry(OffProduct $record): bool
    {
        return $record->status === OffContribution::FAILED
            || ($record->status === OffContribution::QUEUED && (bool) OffContribution::find($record->barcode)?->isStuck());
    }

    /**
     * The review form: "send" for a code to send, "retry" for a failed or stuck one. The row is
     * taken atomically, so a second click while the first is being handled queues nothing.
     */
    private function sendAction(string $name, string $label): Action
    {
        $retry = $name === 'retry';

        return Action::make($name)
            ->label($label)
            ->icon($retry ? Heroicon::OutlinedArrowPath : Heroicon::OutlinedCloudArrowUp)
            ->color('success')
            ->visible(fn (OffProduct $record): bool => OffContribution::canSend()
                && ($retry ? self::canRetry($record) : $record->status === OffContribution::TO_SEND))
            ->modalHeading(fn (OffProduct $record): string => $record->barcode)
            ->modalDescription(__('The data you send becomes public on Open Food Facts (ODbL licence). Check that it contains nothing about a person.'))
            ->modalSubmitActionLabel(__('Send to OFF'))
            ->fillForm(fn (OffProduct $record): array => $retry
                ? self::previousValues($record->barcode)
                : self::typedValues($record->barcode))
            ->schema([
                TextInput::make('name')->label(__('Name'))->required()->maxLength(255),
                Select::make('lang')->label(__('Name language'))->options(self::nameLanguages())->required()->selectablePlaceholder(false),
                TextInput::make('brand')->label(__('Brand'))->maxLength(255),
                TextInput::make('quantity')->label(__('Quantity'))->maxLength(255),
            ])
            ->modalContentFooter(fn (OffProduct $record) => view('filament.admin.unknown-barcode-values', [
                'values' => UnknownBarcodes::values($record->barcode),
            ]))
            ->action(function (OffProduct $record, array $data) use ($retry): void {
                /** @var User $admin */
                $admin = auth()->user();
                $from = match (true) {
                    ! $retry => OffContribution::TO_SEND,
                    $record->status === OffContribution::QUEUED => OffContribution::QUEUED,
                    default => OffContribution::FAILED,
                };

                $clean = fn (mixed $value): ?string => filled($value) ? trim((string) $value) : null;
                $values = [
                    'name' => $clean($data['name'] ?? null),
                    'lang' => in_array($data['lang'] ?? null, Client::NAME_LANGUAGES, true) ? $data['lang'] : self::defaultLanguage(),
                    'brand' => $clean($data['brand'] ?? null),
                    'quantity' => $clean($data['quantity'] ?? null),
                ];

                if (! OffContribution::claimForSending($record->barcode, $from, $values, $admin->id)) {
                    Notification::make()->warning()->title(__('This code is already being sent.'))->send();

                    return;
                }

                SendOffContribution::dispatch($record->barcode);

                Notification::make()->success()->title(__('Queued for sending.'))->send();
            });
    }

    private static function defaultLanguage(): string
    {
        $locale = (string) config('app.locale');

        return in_array($locale, Client::NAME_LANGUAGES, true) ? $locale : 'en';
    }

    /**
     * The most common value the households typed for each field.
     *
     * @return array{name: ?string, lang: string, brand: ?string, quantity: ?string}
     */
    private static function typedValues(string $barcode): array
    {
        $values = UnknownBarcodes::values($barcode);

        return [
            'name' => $values['name'][0]['value'] ?? null,
            'lang' => self::defaultLanguage(),
            'brand' => $values['brand'][0]['value'] ?? null,
            'quantity' => $values['package_description'][0]['value'] ?? null,
        ];
    }

    /**
     * The values of the attempt that failed or got stuck.
     *
     * @return array{name: ?string, lang: string, brand: ?string, quantity: ?string}
     */
    private static function previousValues(string $barcode): array
    {
        $sent = (array) OffContribution::find($barcode)?->sent_values;

        return [
            'name' => $sent['name'] ?? null,
            'lang' => in_array($sent['lang'] ?? null, Client::NAME_LANGUAGES, true) ? $sent['lang'] : self::defaultLanguage(),
            'brand' => $sent['brand'] ?? null,
            'quantity' => $sent['quantity'] ?? null,
        ];
    }

    private function sentValuesAction(): Action
    {
        return Action::make('sent_values')
            ->label(__('Sent values'))
            ->icon(Heroicon::OutlinedDocumentText)
            ->visible(fn (OffProduct $record): bool => in_array($record->status, [OffContribution::SENT, OffContribution::ALREADY_ON_OFF], true))
            ->modalHeading(fn (OffProduct $record): string => $record->barcode)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('Close'))
            ->modalContent(function (OffProduct $record) {
                $contribution = OffContribution::find($record->barcode);
                // Nothing was written for a code that Open Food Facts already knew: the
                // administrator only had it checked.
                $checked = $contribution?->status === OffContribution::ALREADY_ON_OFF;

                return view('filament.admin.off-sent-values', [
                    'values' => (array) $contribution?->sent_values,
                    'languages' => self::nameLanguages(),
                    'by' => $contribution?->decided_by === null ? null : User::find($contribution->decided_by)?->name,
                    'checked' => $checked,
                    'at' => $checked ? null : ($contribution?->sent_at ?? $contribution?->decided_at),
                    'ignored' => $contribution?->status === OffContribution::SENT ? $contribution->error : null,
                ]);
            });
    }

    private function valuesAction(): Action
    {
        return Action::make('values')
            ->label(__('Typed values'))
            ->icon(Heroicon::OutlinedEye)
            ->visible(fn (OffProduct $record): bool => ! in_array($record->status, [OffContribution::SENT, OffContribution::ALREADY_ON_OFF], true))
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
            ->visible(fn (OffProduct $record): bool => $record->status !== $status
                && ! in_array($record->status, [OffContribution::QUEUED, OffContribution::SENT, OffContribution::ALREADY_ON_OFF], true))
            ->schema([
                Textarea::make('note')->label(__('Note'))->maxLength(500),
            ])
            ->action(function (OffProduct $record, array $data) use ($status): void {
                /** @var User $admin */
                $admin = auth()->user();

                $decision = [
                    'status' => $status,
                    'decided_by' => $admin->id,
                    'decided_at' => now(),
                    'note' => filled($data['note'] ?? null) ? $data['note'] : null,
                ];

                // Only a code nobody decided or still editable is written: one being sent or sent
                // keeps its status.
                $saved = OffContribution::whereKey($record->barcode)->whereIn('status', OffContribution::EDITABLE)->update($decision) === 1
                    || OffContribution::query()->insertOrIgnore(['barcode' => $record->barcode, ...$decision]) === 1;

                if (! $saved) {
                    Notification::make()->warning()->title(__('This code is already being sent.'))->send();

                    return;
                }

                Notification::make()->success()->title(__('Decision saved.'))->send();
            });
    }

    private function resetAction(): Action
    {
        return Action::make('reset')
            ->label(__('Reset decision'))
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->visible(fn (OffProduct $record): bool => in_array($record->status, OffContribution::EDITABLE, true))
            ->action(function (OffProduct $record): void {
                OffContribution::whereKey($record->barcode)->whereIn('status', OffContribution::EDITABLE)->delete();

                if (OffContribution::whereKey($record->barcode)->exists()) {
                    Notification::make()->warning()->title(__('This code is already being sent.'))->send();

                    return;
                }

                Notification::make()->success()->title(__('Decision reset.'))->send();
            });
    }
}
