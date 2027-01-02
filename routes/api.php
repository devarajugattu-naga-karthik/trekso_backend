<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BookingController;
use App\Http\Controllers\Api\V1\EmployeeController;
use App\Http\Controllers\Api\V1\EmployeeProfileController;
use App\Http\Controllers\Api\V1\EmployeeRouteController;
use App\Http\Controllers\Api\V1\BusController;
use App\Http\Controllers\Api\V1\DriverController;
use App\Http\Controllers\Api\V1\RouteController;
use App\Http\Controllers\Api\V1\RouteStopController;
use App\Http\Controllers\Api\V1\TripController;
use App\Http\Responses\ApiResponse;

Route::get('/health', function () {
    return response()->json([
        'status' => 'success',
        'message' => 'Trekso Backend API is running',
    ]);
});

Route::prefix('v1')->group(function () {

    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {

        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/profile', [AuthController::class, 'profile']);

        Route::middleware('role:admin,employee,driver')->group(function () {
            Route::get('/buses', [BusController::class, 'index']);
            Route::get('/buses/{id}', [BusController::class, 'show']);
            Route::get('/trips', [TripController::class, 'index']);
            Route::get('/trips/{id}', [TripController::class, 'show']);
        });

        Route::middleware('role:employee,admin')->group(function () {
            Route::get('/employees', [EmployeeController::class, 'index']);
            Route::get('/employees/{id}', [EmployeeController::class, 'show']);
        });

        Route::middleware('role:employee')->group(function () {
            Route::get('/employee/profile', [EmployeeProfileController::class, 'show']);
            Route::put('/employee/profile', [EmployeeProfileController::class, 'update']);
            Route::get('/employee/routes', [EmployeeRouteController::class, 'index']);

            Route::get('/employee/dashboard', function () {
                return ApiResponse::success('Employee access granted.');
            });
        });

        Route::middleware('role:driver')->group(function () {
            Route::get('/driver/dashboard', function () {
                return ApiResponse::success('Driver access granted.');
            });
        });

        Route::middleware('role:admin')->prefix('admin')->group(function () {

            Route::get('/dashboard', function () {
                return ApiResponse::success('Administrator access granted.');
            });

            Route::get('/employees', [EmployeeController::class, 'index']);
            Route::post('/employees', [EmployeeController::class, 'store']);
            Route::get('/trips', [TripController::class, 'index']);
            Route::post('/trips', [TripController::class, 'store']);
            Route::get('/trips/{id}', [TripController::class, 'show']);
            Route::match(['patch', 'put'], '/trips/{id}/status', [TripController::class, 'updateStatus']);
            Route::match(['post', 'patch'], '/trips/{id}/publish', [TripController::class, 'publish']);
            Route::post('/bookings', [BookingController::class, 'store']);
            Route::patch('/bookings/{id}/cancel', [BookingController::class, 'cancel']);
            Route::put('/bookings/{id}/cancel', [BookingController::class, 'cancel']);

            Route::apiResource('buses', BusController::class)
                ->parameters(['buses' => 'id']);

            Route::post('/buses/{id}/assign-driver', [BusController::class, 'assignDriver']);
            Route::delete('/buses/{id}/assign-driver', [BusController::class, 'removeDriver']);

            Route::apiResource('drivers', DriverController::class)
                ->parameters(['drivers' => 'id']);

            Route::get('/routes', [RouteController::class, 'index']);
            Route::post('/routes', [RouteController::class, 'store']);
            Route::get('/routes/{id}', [RouteController::class, 'show']);
            Route::put('/routes/{id}', [RouteController::class, 'update']);
            Route::patch('/routes/{id}/status', [RouteController::class, 'updateStatus']);

            Route::get('/routes/{id}/stops', [RouteStopController::class, 'index']);
            Route::post('/routes/{id}/stops', [RouteStopController::class, 'store']);
            Route::put('/routes/{id}/stops/{stopId}', [RouteStopController::class, 'update']);
            Route::delete('/routes/{id}/stops/{stopId}', [RouteStopController::class, 'destroy']);
        });
    });
});

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');