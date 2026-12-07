<?php

use App\Http\Controllers\AssetLinksController;
use App\Http\Controllers\InviteController;
use App\Http\Middleware\NoReferrer;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// Every pantry style component in day and evening light, for whoever works on the style.
Route::get('styleguide', function () {
    abort_unless(app()->isLocal() || config('app.debug'), 404);

    return view('styleguide');
})->name('styleguide');

// Digital Asset Links for the Android app: public, no session or cookies.
Route::get('.well-known/assetlinks.json', AssetLinksController::class)
    ->withoutMiddleware([
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
    ])
    ->name('assetlinks');

// Public privacy policy, linked from the sign-in pages and the app store listing.
Route::view('privacy', 'privacy')->name('privacy');

// Invitation links carry a secret token: no Referer, and the same rate limit as the API.
Route::middleware([NoReferrer::class, 'throttle:invitations'])
    ->where(['token' => '[A-Za-z0-9_-]{16,128}'])
    ->group(function () {
        Route::get('invite/{token}', [InviteController::class, 'show'])->name('invite.show');
        Route::post('invite/{token}/accept', [InviteController::class, 'accept'])->middleware(config('comelo.email_verification') ? ['auth', 'verified'] : ['auth'])->name('invite.accept');
    });

Route::middleware(config('comelo.email_verification') ? ['auth', 'verified'] : ['auth'])->group(function () {
    Route::livewire('/', 'pages::pantry')->name('home');
    // Kept for the links and redirects of the starter kit.
    Route::redirect('dashboard', '/')->name('dashboard');
});

require __DIR__.'/settings.php';
