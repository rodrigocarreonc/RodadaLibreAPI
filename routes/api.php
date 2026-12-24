<?php

use App\Http\Controllers\Admin\ChangeRequestController;
use App\Http\Controllers\Admin\UserRoleController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ContributionController;
use App\Http\Controllers\PhotoController;
use App\Http\Controllers\PlaceController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/places', [PlaceController::class, 'index']);
    Route::get('/places/{place}', [PlaceController::class, 'show']);

    Route::group(['middleware' => 'auth:api'], function ($router) {
        Route::post('/places', [PlaceController::class, 'store']);
        Route::put('/places/{place}', [PlaceController::class, 'update']);
        Route::delete('/places/{place}', [PlaceController::class, 'destroy']);

        Route::post('/photos/upload', [PhotoController::class, 'upload']);

        Route::get('/contributions', [ContributionController::class, 'index']);

        Route::middleware(['role:admin|moderator'])->prefix('moderation')->group(function () {
            Route::get('/requests', [ChangeRequestController::class, 'index']);
            Route::post('/requests/{id}/approve', [ChangeRequestController::class, 'approve']);
            Route::post('/requests/{id}/reject', [ChangeRequestController::class, 'reject']);
        });

        Route::middleware(['role:admin'])->prefix('admin')->group(function () {
            Route::get('/users', [UserRoleController::class, 'index']);
            Route::put('/users/{id}/role', [UserRoleController::class, 'updateRole']);
        });
    });

    Route::group(['middleware' => 'api', 'prefix' => 'auth'], function ($router) {
        Route::post('/login', [AuthController::class, 'login']);
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/refresh', [AuthController::class, 'refresh']);
        Route::post('/me', [AuthController::class, 'me']);
        Route::put('/me', [AuthController::class, 'update']);
        Route::put('/me/password', [AuthController::class, 'updatePassword']);
        Route::delete('/me', [AuthController::class, 'destroy']);
    });
});
