<?php

use App\Http\Controllers\Api\V1\Admin\AmenityController as AdminAmenityController;
use App\Http\Controllers\Api\V1\Admin\CurrencyController as AdminCurrencyController;
use App\Http\Controllers\Api\V1\Admin\LocationController as AdminLocationController;
use App\Http\Controllers\Api\V1\Admin\PropertyController as AdminPropertyController;
use App\Http\Controllers\Api\V1\Admin\PropertyTypeController as AdminPropertyTypeController;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Auth\ProfileController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\Auth\TokenController;
use App\Http\Controllers\Api\V1\Catalog\AmenityController;
use App\Http\Controllers\Api\V1\Catalog\CurrencyController;
use App\Http\Controllers\Api\V1\Catalog\LocationController;
use App\Http\Controllers\Api\V1\Catalog\PropertyTypeController;
use App\Http\Controllers\Api\V1\Landlord\BedController as AdminBedController;
use App\Http\Controllers\Api\V1\Landlord\BedController as LandlordBedController;
use App\Http\Controllers\Api\V1\Landlord\PropertyController as LandlordPropertyController;
use App\Http\Controllers\Api\V1\Landlord\PropertyImageController as AdminPropertyImageController;
use App\Http\Controllers\Api\V1\Landlord\PropertyImageController as LandlordPropertyImageController;
use App\Http\Controllers\Api\V1\Landlord\RoomController as AdminRoomController;
use App\Http\Controllers\Api\V1\Landlord\RoomController as LandlordRoomController;
use App\Http\Controllers\Api\V1\Landlord\UnitController as AdminUnitController;
use App\Http\Controllers\Api\V1\Landlord\UnitController as LandlordUnitController;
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

// Public reference data (active records only)
Route::middleware(['throttle:api'])->group(function () {
    Route::get('/locations', [LocationController::class, 'index']);
    Route::get('/locations/{id}', [LocationController::class, 'show'])->whereNumber('id');
    Route::get('/property-types', [PropertyTypeController::class, 'index']);
    Route::get('/amenities', [AmenityController::class, 'index']);
    Route::get('/currencies', [CurrencyController::class, 'index']);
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

    // Admin reference data: gated by permission (not role) so finer admin roles can be added later.
    Route::prefix('admin')->group(function () {
        Route::middleware('permission:locations.manage')->group(function () {
            Route::apiResource('locations', AdminLocationController::class)->except('destroy');
        });
        Route::middleware('permission:property_types.manage')->group(function () {
            Route::apiResource('property-types', AdminPropertyTypeController::class)->except('destroy')
                ->parameters(['property-types' => 'propertyType']);
        });
        Route::middleware('permission:amenities.manage')->group(function () {
            Route::apiResource('amenities', AdminAmenityController::class)->except('destroy');
        });
        Route::middleware('permission:properties.view_all')->group(function () {
            Route::get('properties', [AdminPropertyController::class, 'index']);
            Route::get('properties/{property}', [AdminPropertyController::class, 'show'])->whereNumber('property');
        });
        Route::middleware('permission:properties.manage')->group(function () {
            Route::post('properties', [AdminPropertyController::class, 'store']);
            Route::match(['put', 'patch'], 'properties/{property}', [AdminPropertyController::class, 'update'])->whereNumber('property');
            Route::delete('properties/{property}', [AdminPropertyController::class, 'destroy'])->whereNumber('property');
            Route::post('properties/{property}/restore', [AdminPropertyController::class, 'restore'])->whereNumber('property');
        });
        Route::middleware('permission:properties.approve')->group(function () {
            Route::post('properties/{property}/approve', [AdminPropertyController::class, 'approve'])->whereNumber('property');
            Route::post('properties/{property}/reject', [AdminPropertyController::class, 'reject'])->whereNumber('property');
            Route::post('properties/{property}/revoke', [AdminPropertyController::class, 'revoke'])->whereNumber('property');
        });
        Route::middleware('permission:properties.feature')->group(function () {
            Route::post('properties/{property}/feature', [AdminPropertyController::class, 'feature'])->whereNumber('property');
            Route::post('properties/{property}/unfeature', [AdminPropertyController::class, 'unfeature'])->whereNumber('property');
        });
        Route::prefix('properties/{landlordProperty}')->middleware(['permission:units.manage', 'throttle:writes'])->group(function () {
            Route::get('units', [AdminUnitController::class, 'index']);
            Route::post('units', [AdminUnitController::class, 'store']);
        });
        Route::prefix('units/{landlordUnit}')->middleware(['permission:units.manage', 'throttle:writes'])->group(function () {
            Route::get('/', [AdminUnitController::class, 'show']);
            Route::match(['put', 'patch'], '/', [AdminUnitController::class, 'update']);
            Route::delete('/', [AdminUnitController::class, 'destroy']);
            Route::post('restore', [AdminUnitController::class, 'restore']);
            Route::get('rooms', [AdminRoomController::class, 'index']);
            Route::post('rooms', [AdminRoomController::class, 'store']);
        });
        Route::prefix('rooms/{landlordRoom}')->middleware(['permission:units.manage', 'throttle:writes'])->group(function () {
            Route::get('/', [AdminRoomController::class, 'show']);
            Route::match(['put', 'patch'], '/', [AdminRoomController::class, 'update']);
            Route::delete('/', [AdminRoomController::class, 'destroy']);
            Route::post('restore', [AdminRoomController::class, 'restore']);
            Route::get('beds', [AdminBedController::class, 'index']);
            Route::post('beds', [AdminBedController::class, 'store']);
        });
        Route::prefix('beds/{landlordBed}')->middleware(['permission:units.manage', 'throttle:writes'])->group(function () {
            Route::get('/', [AdminBedController::class, 'show']);
            Route::match(['put', 'patch'], '/', [AdminBedController::class, 'update']);
            Route::delete('/', [AdminBedController::class, 'destroy']);
            Route::post('restore', [AdminBedController::class, 'restore']);
        });
        Route::prefix('properties/{landlordProperty}/images')->middleware(['permission:properties.manage', 'throttle:writes'])->group(function () {
            Route::get('/', [AdminPropertyImageController::class, 'index']);
            Route::post('/', [AdminPropertyImageController::class, 'store'])->middleware('throttle:uploads');
            Route::put('order', [AdminPropertyImageController::class, 'reorder']);
            Route::patch('{image}', [AdminPropertyImageController::class, 'update'])->whereNumber('image');
            Route::post('{image}/cover', [AdminPropertyImageController::class, 'cover'])->whereNumber('image');
            Route::delete('{image}', [AdminPropertyImageController::class, 'destroy'])->whereNumber('image');
        });
        Route::middleware('permission:settings.manage')->group(function () {
            Route::apiResource('currencies', AdminCurrencyController::class)->except('destroy');
        });
    });

    // Role-protected test ping endpoints
    Route::prefix('admin')->middleware(['role:platform_owner'])->group(function () {
        Route::get('/ping', fn () => response()->json(['data' => ['message' => 'admin pong']]));
    });

    Route::prefix('landlord')->middleware(['role:landlord', 'throttle:writes'])->group(function () {
        Route::get('/ping', fn () => response()->json(['data' => ['message' => 'landlord pong']]));

        Route::apiResource('properties', LandlordPropertyController::class)
            ->parameters(['properties' => 'landlordProperty']);
        Route::post('properties/{landlordProperty}/restore', [LandlordPropertyController::class, 'restore']);
        Route::post('properties/{landlordProperty}/resubmit', [LandlordPropertyController::class, 'resubmit']);
        Route::get('properties/{landlordProperty}/units', [LandlordUnitController::class, 'index']);
        Route::post('properties/{landlordProperty}/units', [LandlordUnitController::class, 'store']);
        Route::get('units/{landlordUnit}/rooms', [LandlordRoomController::class, 'index']);
        Route::post('units/{landlordUnit}/rooms', [LandlordRoomController::class, 'store']);
        Route::get('rooms/{landlordRoom}', [LandlordRoomController::class, 'show']);
        Route::match(['put', 'patch'], 'rooms/{landlordRoom}', [LandlordRoomController::class, 'update']);
        Route::delete('rooms/{landlordRoom}', [LandlordRoomController::class, 'destroy']);
        Route::post('rooms/{landlordRoom}/restore', [LandlordRoomController::class, 'restore']);
        Route::get('rooms/{landlordRoom}/beds', [LandlordBedController::class, 'index']);
        Route::post('rooms/{landlordRoom}/beds', [LandlordBedController::class, 'store']);
        Route::get('beds/{landlordBed}', [LandlordBedController::class, 'show']);
        Route::match(['put', 'patch'], 'beds/{landlordBed}', [LandlordBedController::class, 'update']);
        Route::delete('beds/{landlordBed}', [LandlordBedController::class, 'destroy']);
        Route::post('beds/{landlordBed}/restore', [LandlordBedController::class, 'restore']);

        Route::get('properties/{landlordProperty}/images', [LandlordPropertyImageController::class, 'index']);
        Route::post('properties/{landlordProperty}/images', [LandlordPropertyImageController::class, 'store'])
            ->middleware('throttle:uploads');
        Route::put('properties/{landlordProperty}/images/order', [LandlordPropertyImageController::class, 'reorder']);
        Route::patch('properties/{landlordProperty}/images/{image}', [LandlordPropertyImageController::class, 'update'])->whereNumber('image');
        Route::post('properties/{landlordProperty}/images/{image}/cover', [LandlordPropertyImageController::class, 'cover'])->whereNumber('image');
        Route::delete('properties/{landlordProperty}/images/{image}', [LandlordPropertyImageController::class, 'destroy'])->whereNumber('image');

        Route::get('units/{landlordUnit}', [LandlordUnitController::class, 'show']);
        Route::match(['put', 'patch'], 'units/{landlordUnit}', [LandlordUnitController::class, 'update']);
        Route::delete('units/{landlordUnit}', [LandlordUnitController::class, 'destroy']);
        Route::post('units/{landlordUnit}/restore', [LandlordUnitController::class, 'restore']);
    });

    Route::prefix('tenant')->middleware(['role:tenant'])->group(function () {
        Route::get('/ping', fn () => response()->json(['data' => ['message' => 'tenant pong']]));
    });
});
