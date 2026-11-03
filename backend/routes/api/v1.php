<?php

use App\Http\Controllers\Api\V1\Auth\EmailVerificationController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Auth\ProfileController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\Auth\TokenController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 Routes
|--------------------------------------------------------------------------
|
| Base path: /api/v1
|
*/

// Health check
Route::get('/health', function () {
    $dbConnected = true;
    try {
        DB::connection()->getPdo();
    } catch (Throwable $e) {
        $dbConnected = false;
    }

    $status = $dbConnected ? 'ok' : 'degraded';

    return response()->json([
        'status' => $status,
        'timestamp' => now()->toIso8601String(),
        'services' => [
            'database' => $dbConnected ? 'connected' : 'disconnected',
        ],
    ], $dbConnected ? 200 : 503);
});

// Guest Auth Routes (Rate limited)
Route::middleware(['throttle:auth'])->group(function () {
    Route::post('/register', RegisterController::class);
    Route::post('/login', [LoginController::class, 'login']);
    Route::post('/auth/token', TokenController::class);
    Route::post('/forgot-password', [PasswordResetController::class, 'forgotPassword']);
    Route::post('/reset-password', [PasswordResetController::class, 'resetPassword']);
});

// Signed email verification
Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name('verification.verify');

// Authenticated Routes (Sanctum + Active User)
Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::post('/logout', [LoginController::class, 'logout']);

    // Profile & Password
    Route::get('/me', [ProfileController::class, 'show']);
    Route::patch('/me', [ProfileController::class, 'update']);
    Route::put('/me/password', [ProfileController::class, 'updatePassword']);

    // Email verification notification
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'sendNotification'])
        ->middleware('throttle:6,1');

    // Role-protected test ping endpoints
    Route::prefix('admin')->middleware(['role:platform_owner'])->group(function () {
        Route::get('/ping', fn () => response()->json(['data' => ['message' => 'admin pong']]));
    });

    Route::prefix('landlord')->middleware(['role:landlord'])->group(function () {
        Route::get('/ping', fn () => response()->json(['data' => ['message' => 'landlord pong']]));
    });

    Route::prefix('tenant')->middleware(['role:tenant'])->group(function () {
        Route::get('/ping', fn () => response()->json(['data' => ['message' => 'tenant pong']]));
    });
});
