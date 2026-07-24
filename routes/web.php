<?php

use App\Http\Controllers\Admin\OAuthClientsController;
use App\Http\Controllers\Admin\PermissionsController;
use App\Http\Controllers\Admin\RolesController;
use App\Http\Controllers\Admin\TeamsController;
use App\Http\Controllers\Admin\UsersController;
use App\Http\Controllers\Auth\AuthController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return Auth::check()
        ? redirect()->route('admin.dashboard')
        : redirect()->route('login');
})->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/admin', function () {
        return view('admin.index');
    })->name('admin.dashboard');

    // Users
    Route::get('admin/users', [UsersController::class, 'index'])->name('admin.users.index');
    Route::get('admin/users/create', [UsersController::class, 'create'])->name('admin.users.create');
    Route::post('admin/users', [UsersController::class, 'store'])->name('admin.users.store');
    Route::get('admin/users/{record}/edit', [UsersController::class, 'edit'])->name('admin.users.edit');
    Route::put('admin/users/{record}', [UsersController::class, 'update'])->name('admin.users.update');
    Route::delete('admin/users/{record}', [UsersController::class, 'destroy'])->name('admin.users.destroy');

    // Teams
    Route::get('admin/teams', [TeamsController::class, 'index'])->name('admin.teams.index');
    Route::get('admin/teams/create', [TeamsController::class, 'create'])->name('admin.teams.create');
    Route::post('admin/teams', [TeamsController::class, 'store'])->name('admin.teams.store');
    Route::get('admin/teams/{record}/edit', [TeamsController::class, 'edit'])->name('admin.teams.edit');
    Route::put('admin/teams/{record}', [TeamsController::class, 'update'])->name('admin.teams.update');
    Route::delete('admin/teams/{record}', [TeamsController::class, 'destroy'])->name('admin.teams.destroy');

    // Roles
    Route::get('admin/roles', [RolesController::class, 'index'])->name('admin.roles.index');
    Route::get('admin/roles/create', [RolesController::class, 'create'])->name('admin.roles.create');
    Route::post('admin/roles', [RolesController::class, 'store'])->name('admin.roles.store');
    Route::get('admin/roles/{record}/edit', [RolesController::class, 'edit'])->name('admin.roles.edit');
    Route::put('admin/roles/{record}', [RolesController::class, 'update'])->name('admin.roles.update');
    Route::delete('admin/roles/{record}', [RolesController::class, 'destroy'])->name('admin.roles.destroy');

    // Permissions
    Route::get('admin/permissions', [PermissionsController::class, 'index'])->name('admin.permissions.index');
    Route::get('admin/permissions/create', [PermissionsController::class, 'create'])->name('admin.permissions.create');
    Route::post('admin/permissions', [PermissionsController::class, 'store'])->name('admin.permissions.store');
    Route::get('admin/permissions/import', [PermissionsController::class, 'import'])->name('admin.permissions.import');
    Route::post('admin/permissions/import', [PermissionsController::class, 'importStore'])->name('admin.permissions.import-store');
    Route::get('admin/permissions/{record}/edit', [PermissionsController::class, 'edit'])->name('admin.permissions.edit');
    Route::put('admin/permissions/{record}', [PermissionsController::class, 'update'])->name('admin.permissions.update');
    Route::delete('admin/permissions/{record}', [PermissionsController::class, 'destroy'])->name('admin.permissions.destroy');

    // OAuth Clients
    Route::get('admin/oauth-clients', [OAuthClientsController::class, 'index'])->name('admin.oauth-clients.index');
    Route::get('admin/oauth-clients/create', [OAuthClientsController::class, 'create'])->name('admin.oauth-clients.create');
    Route::post('admin/oauth-clients', [OAuthClientsController::class, 'store'])->name('admin.oauth-clients.store');
    Route::get('admin/oauth-clients/{record}/created', [OAuthClientsController::class, 'created'])->name('admin.oauth-clients.created');
    Route::get('admin/oauth-clients/{record}/edit', [OAuthClientsController::class, 'edit'])->name('admin.oauth-clients.edit');
    Route::put('admin/oauth-clients/{record}', [OAuthClientsController::class, 'update'])->name('admin.oauth-clients.update');
    Route::post('admin/oauth-clients/{record}/regenerate-secret', [OAuthClientsController::class, 'regenerateSecret'])->name('admin.oauth-clients.regenerate-secret');
    Route::get('admin/oauth-clients/{record}/regenerated', [OAuthClientsController::class, 'regenerated'])->name('admin.oauth-clients.regenerated');
    Route::delete('admin/oauth-clients/{record}', [OAuthClientsController::class, 'destroy'])->name('admin.oauth-clients.destroy');
});
