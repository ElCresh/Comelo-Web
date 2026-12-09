<?php

use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

Route::middleware(['auth'])->group(function () {
    Route::livewire('settings', 'pages::settings.index')->name('settings');

    // The profile page became the account page.
    Route::permanentRedirect('settings/profile', 'settings/account');

    Route::livewire('settings/account', 'pages::settings.account')->name('settings.account');
});

Route::middleware(config('comelo.email_verification') ? ['auth', 'verified'] : ['auth'])->group(function () {
    Route::livewire('settings/appearance', 'pages::settings.appearance')->name('settings.appearance');

    Route::livewire('settings/preferences', 'pages::settings.preferences')->name('settings.preferences');

    Route::livewire('settings/households', 'pages::settings.households')->name('settings.households');

    Route::livewire('settings/households/{household}', 'pages::settings.household')->name('settings.household');

    Route::livewire('settings/security', 'pages::settings.security')
        ->middleware(
            when(
                Features::canManageTwoFactorAuthentication()
                    && Features::optionEnabled(Features::twoFactorAuthentication(), 'confirmPassword'),
                ['password.confirm'],
                [],
            ),
        )
        ->name('settings.security');

    Route::livewire('settings/devices', 'pages::settings.devices')->name('settings.devices');
});
