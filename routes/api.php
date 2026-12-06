<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\InstanceController;
use App\Http\Controllers\Api\V1\MeController;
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

    Route::get('me/settings', [SettingsController::class, 'show']);
    Route::put('me/settings', [SettingsController::class, 'update']);
});
