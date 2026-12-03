<?php

use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\PasswordController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Auth\ProfileController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Api\V1\Auth\TokenController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Auth (docs/ARCHITECTURE.md §11) — /api/v1/auth/*
|--------------------------------------------------------------------------
| The SPA signs in with Sanctum session cookies (GET /sanctum/csrf-cookie
| first); external clients send device_name to receive a bearer token.
*/

Route::prefix('auth')->name('auth.')->group(function (): void {
    Route::post('login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login');

    Route::post('forgot-password', [PasswordResetController::class, 'sendResetLink'])
        ->middleware('throttle:6,1')
        ->name('forgot-password');

    Route::post('reset-password', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:6,1')
        ->name('reset-password');

    Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('me', [AuthController::class, 'me'])->name('me');

        Route::put('password', [PasswordController::class, 'update'])->name('password.update');

        Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::post('profile/avatar', [ProfileController::class, 'updateAvatar'])
            ->middleware('throttle:uploads')
            ->name('profile.avatar');

        Route::get('sessions', [SessionController::class, 'index'])->name('sessions.index');
        Route::post('sessions/logout-others', [SessionController::class, 'logoutOthers'])->name('sessions.logout-others');
        Route::delete('sessions/{session}', [SessionController::class, 'destroy'])
            ->where('session', '[a-f0-9]{64}')
            ->name('sessions.destroy');

        Route::get('tokens', [TokenController::class, 'index'])->name('tokens.index');
        Route::delete('tokens/{token}', [TokenController::class, 'destroy'])
            ->whereNumber('token')
            ->name('tokens.destroy');
    });
});
