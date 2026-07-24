<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\MeController;
use App\Http\Controllers\Api\SsoSyncController;
use App\Http\Middleware\AuthenticateClientCredentials;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;

// Public
Route::post('/login', [AuthController::class, 'login']);

// Protected (user tokens)
Route::middleware(['auth:api', StartSession::class])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);

    // User info
    Route::get('/me', [MeController::class, 'show']);
    Route::get('/me/roles', [MeController::class, 'roles']);
    Route::get('/me/permissions', [MeController::class, 'permissions']);
    Route::get('/me/teams', [MeController::class, 'teams']);
    Route::post('/me/switch-team', [MeController::class, 'switchTeam']);
});

// SSO Sync (client ID + secret)
Route::middleware(AuthenticateClientCredentials::class)->group(function () {
    Route::get('/sso/sync', [SsoSyncController::class, 'sync']);
    Route::get('/sso/sync/snapshot', [SsoSyncController::class, 'snapshot']);
});
