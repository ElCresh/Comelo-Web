<?php

namespace App\Filament\Resources\Users;

use App\Domain\Admin\GrantAdmin;
use App\Domain\Admin\LastAdmin;
use App\Domain\Admin\RevokeAdmin;
use App\Domain\Households\DeleteAccount;
use App\Filament\CountedLabel;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * The people with an account, and who administers the instance. It shows only what is needed to
 * manage the role: no time zone, settings, tokens, two-factor secrets or household details.
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $slug = 'users';

    protected static ?int $navigationSort = 3;

    public static function getModelLabel(): string
    {
        return __('User');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Users');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('households'))
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable()->sortable(),
                TextColumn::make('email')->label(__('Email'))->searchable()->sortable(),
                IconColumn::make('email_verified')->label(__('Email verified'))->boolean()
                    ->extraCellAttributes(['data-label' => __('Verified')])
                    ->state(fn (User $record): bool => $record->email_verified_at !== null),
                IconColumn::make('two_factor')->label(__('Two-factor authentication'))->boolean()
                    ->extraCellAttributes(['data-label' => __('2FA')])
                    ->state(fn (User $record): bool => $record->two_factor_confirmed_at !== null),
                IconColumn::make('is_admin')->label(__('Administrator'))->boolean()->sortable()
                    ->extraCellAttributes(['data-label' => __('Admin')]),
                TextColumn::make('households_count')->label(__('Households'))->sortable()
                    ->extraCellAttributes(['data-label' => __('Households')]),
                TextColumn::make('created_at')->label(__('Registered'))->date('j M Y')->dateTimeTooltip()->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Filter::make('administrators')
                    ->label(fn (): HtmlString => CountedLabel::make(__('Administrators'), once(fn (): int => User::query()->where('is_admin', true)->count())))
                    ->indicator(__('Administrators'))
                    ->query(fn (Builder $query): Builder => $query->where('is_admin', true)),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->recordActions([
                self::makeAdminAction(),
                self::removeAdminAction(),
                self::deleteUserAction(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
        ];
    }

    private static function makeAdminAction(): Action
    {
        return Action::make('makeAdmin')
            ->label(__('Make administrator'))
            ->icon(Heroicon::OutlinedShieldCheck)
            ->visible(fn (User $record): bool => ! $record->is_admin)
            ->requiresConfirmation()
            ->action(function (User $record, GrantAdmin $grant): void {
                $grant($record);

                Notification::make()->success()->title(__('Administrator role granted.'))->send();
            });
    }

    /**
     * Deletes the account the way the person would from their own settings. Administrators are
     * left out: their role is removed first, which keeps the last-administrator rule in one place.
     */
    private static function deleteUserAction(): Action
    {
        return Action::make('deleteUser')
            ->label(__('Delete account'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (User $record): bool => ! $record->is_admin)
            ->requiresConfirmation()
            ->modalHeading(fn (User $record): string => __('Delete the account of :name?', ['name' => $record->name]))
            ->modalDescription(__('Their households pass to the oldest member; households with nobody else are deleted. This cannot be undone.'))
            ->action(function (User $record, DeleteAccount $deleteAccount): void {
                $deleteAccount($record);

                Notification::make()->success()->title(__('Account deleted.'))->send();
            });
    }

    private static function removeAdminAction(): Action
    {
        return Action::make('removeAdmin')
            ->label(__('Remove administrator'))
            ->icon(Heroicon::OutlinedShieldExclamation)
            ->color('danger')
            ->visible(fn (User $record): bool => $record->is_admin && ! $record->is(auth()->user()))
            ->requiresConfirmation()
            ->action(function (User $record, RevokeAdmin $revoke): void {
                try {
                    $revoke($record);
                } catch (LastAdmin) {
                    Notification::make()->danger()->title(__('The last administrator cannot be removed.'))->send();

                    return;
                }

                Notification::make()->success()->title(__('Administrator role removed.'))->send();
            });
    }
}
