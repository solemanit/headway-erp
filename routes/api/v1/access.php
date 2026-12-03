<?php

use App\Http\Controllers\Api\V1\Admin\LoginActivityController;
use App\Http\Controllers\Api\V1\Admin\PermissionController;
use App\Http\Controllers\Api\V1\Admin\RoleController;
use App\Http\Controllers\Api\V1\Admin\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Access control (docs/ARCHITECTURE.md §11) — users, roles, permissions,
| login activity. Authorization is enforced by UserPolicy / RolePolicy.
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
    Route::get('users/options', [UserController::class, 'options'])->name('users.options');
    Route::post('users/{user}/activate', [UserController::class, 'activate'])->name('users.activate');
    Route::post('users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
    Route::put('users/{user}/roles', [UserController::class, 'updateRoles'])->name('users.roles.update');
    Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
    Route::apiResource('users', UserController::class)->whereNumber('user');

    Route::put('roles/{role}/permissions', [RoleController::class, 'updatePermissions'])->name('roles.permissions.update');
    Route::apiResource('roles', RoleController::class)->whereNumber('role');

    Route::get('permissions', [PermissionController::class, 'index'])->name('permissions.index');

    Route::get('login-activities', [LoginActivityController::class, 'index'])->name('login-activities.index');
});
