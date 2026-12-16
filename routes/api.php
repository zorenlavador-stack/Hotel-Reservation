<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\ReservationController;
use App\Http\Controllers\Api\RoomController;
use App\Http\Controllers\Api\ServiceController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Admin\RoomController as AdminRoomController;
use App\Http\Controllers\Api\SummaryController;

Route::prefix('v1')->group(function () {

    // Public
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/login', [AuthController::class, 'login']);

    // Logged in (Bearer token)
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);

        Route::get('/rooms', [RoomController::class, 'index']);
        Route::get('/rooms/{room}', [RoomController::class, 'show']);
        Route::get('/services', [ServiceController::class, 'index']);

        Route::get('/reservations', [ReservationController::class, 'index']);
        Route::get('/reservations/{reservation}', [ReservationController::class, 'show']);
        Route::post('/reservations', [ReservationController::class, 'store'])->middleware('idempotent');
        Route::post('/reservations/{reservation}/cancel', [ReservationController::class, 'cancel']);
        Route::post('/reservations/{reservation}/payments', [PaymentController::class, 'store'])->middleware('idempotent');

        Route::get('/summary', [SummaryController::class, 'show']);

        // Admin only
        Route::middleware('admin')->prefix('admin')->group(function () {
            Route::get('/rooms', [AdminRoomController::class, 'index']);
            Route::post('/rooms', [AdminRoomController::class, 'store'])->middleware('idempotent');
            Route::put('/rooms/{room}', [AdminRoomController::class, 'update']);
            Route::delete('/rooms/{room}', [AdminRoomController::class, 'destroy']);
            Route::post('/rooms/{room}/photo', [AdminRoomController::class, 'uploadPhoto']);
        });
    });
});
