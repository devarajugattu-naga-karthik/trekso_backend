<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\EmployeeController;
use App\Http\Controllers\Api\V1\EmployeeProfileController;
use App\Http\Controllers\Api\V1\BusController;
use App\Http\Controllers\Api\V1\TripController;
use App\Http\Responses\ApiResponse;

// Public API health endpoint
Route::get('/health', function () {
    return response()->json([
        'status' => 'success',
        'message' => 'Trekso Backend API is running',
    ]);
});

// API Version 1 routes
Route::prefix('v1')->group(function () {

    // Public routes
    Route::post('/login', [AuthController::class, 'login']);

    // Authenticated routes
    Route::middleware('auth:sanctum')->group(function () {

        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/profile', [AuthController::class, 'profile']);

        // Shared read routes available to all authenticated roles
        Route::middleware('role:admin,employee,driver')->group(function () {
            Route::get('/buses', [BusController::class, 'index']);
            Route::get('/buses/{id}', [BusController::class, 'show']);
            Route::get('/trips', [TripController::class, 'index']);
        });

        // Employee and Admin can view employees
        Route::middleware('role:employee,admin')->group(function () {
            Route::get('/employees', [EmployeeController::class, 'index']);
            Route::get('/employees/{id}', [EmployeeController::class, 'show']);
        });

        // Employee-only access
        Route::middleware('role:employee')->group(function () {

            // Authenticated employee profile
            Route::get('/employee/profile', [EmployeeProfileController::class, 'show']);
            Route::put('/employee/profile', [EmployeeProfileController::class, 'update']);
            Route::get('/employee/dashboard', function () {
                return ApiResponse::success('Employee access granted.');
            });
        });

        // Driver-only access
        Route::middleware('role:driver')->group(function () {
            Route::get('/driver/dashboard', function () {
                return ApiResponse::success('Driver access granted.');
            });
        });

        // Administrator-only access
        Route::middleware('role:admin')->group(function () {
            Route::get('/admin/dashboard', function () {
                return ApiResponse::success('Administrator access granted.');
            });

            Route::get('/admin/employees', [EmployeeController::class, 'index']);
            Route::get('/admin/buses', [BusController::class, 'index']);
            Route::get('/admin/trips', [TripController::class, 'index']);

            Route::post('/employees', [EmployeeController::class, 'store']);
        });

    });

});

// Existing Sanctum authenticated user endpoint
Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');
