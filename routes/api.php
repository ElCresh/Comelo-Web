<?php

use App\Domain\Households\HouseholdFor;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\HouseholdController;
use App\Http\Controllers\Api\V1\InstanceController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MemberController;
use App\Http\Controllers\Api\V1\MembershipController;
use App\Http\Controllers\Api\V1\OwnerController;
use App\Http\Controllers\Api\V1\SettingsController;
use Illuminate\Support\Facades\Route;

/*
| Routes of the API, under /api/v1 (see shared/api/openapi.yaml). The api middleware
| group sets the language of the messages (SetLocale).
*/

Route::get('instance', InstanceController::class)->middleware('throttle:api');

Route::middleware('throttle:auth')->group(function () {
    Route::post('auth/register', [AuthController::class, 'register']);
    Route::post('auth/token', [AuthController::class, 'store']);
});

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::delete('auth/token', [AuthController::class, 'destroy']);

    Route::get('me', [MeController::class, 'show']);
    Route::patch('me', [MeController::class, 'update']);
    Route::delete('me', [MeController::class, 'destroy']);

    Route::get('me/settings', [SettingsController::class, 'show']);
    Route::put('me/settings', [SettingsController::class, 'update']);

    Route::get('households', [HouseholdController::class, 'index']);
    Route::post('households', [HouseholdController::class, 'store']);

    // Every route with {householdId} resolves it to a household of the signed-in person;
    // anything else (non-member, deleted, malformed id) is a 404.
    Route::bind('householdId', fn (string $value) => app(HouseholdFor::class)(request()->user(), $value));

    Route::prefix('households/{householdId}')->group(function () {
        Route::get('/', [HouseholdController::class, 'show']);
        Route::patch('/', [HouseholdController::class, 'update']);
        Route::delete('/', [HouseholdController::class, 'destroy']);

        Route::patch('membership', [MembershipController::class, 'update']);

        Route::get('members', [MemberController::class, 'index']);
        Route::delete('members/{userId}', [MemberController::class, 'destroy'])->whereNumber('userId');

        Route::post('owner', [OwnerController::class, 'store']);
    });
});
