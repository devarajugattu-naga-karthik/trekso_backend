<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\V1\EmployeeController;
use App\Http\Controllers\Api\V1\BusController;
use App\Http\Controllers\Api\V1\TripController;

// Existing API health endpoint
Route::get('/health', function () {
    return response()->json([
        'status' => 'success',
        'message' => 'Trekso Backend API is running',
    ]);
});

// API Version 1 routes
Route::prefix('v1')->group(function () {

    // Employee routes
    Route::get('/employees', [EmployeeController::class, 'index']);
    Route::get('/employees/{id}', [EmployeeController::class, 'show']);
    Route::post('/employees', [EmployeeController::class, 'store']);

    // Bus routes
    Route::get('/buses', [BusController::class, 'index']);
    Route::get('/buses/{id}', [BusController::class, 'show']);

    // Trip routes
    Route::get('/trips', [TripController::class, 'index']);

});

// Existing Sanctum authenticated user endpoint
Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');
