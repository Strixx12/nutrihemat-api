<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\FoodController;
use App\Http\Controllers\Api\FoodLogController;
use App\Http\Controllers\Api\MlRecommendationController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('throttle:api')->group(function () {
    // Endpoint Public (Autentikasi)
    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/login', [AuthController::class, 'login']);

    // Endpoint Terproteksi Laravel Sanctum
    Route::middleware('auth:sanctum')->group(function () {
        // Profil & Sesi Pengguna
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::put('/auth/profile', [AuthController::class, 'updateProfile']);

        // Master Data Makanan Ekonomis
        Route::get('/foods', [FoodController::class, 'index']);
        Route::get('/foods/{id}', [FoodController::class, 'show'])->whereNumber('id');
        Route::post('/foods', [FoodController::class, 'store'])->middleware('role:admin');

        // Catatan Konsumsi Harian (Food Logs)
        Route::get('/logs', [FoodLogController::class, 'index']);
        Route::post('/logs', [FoodLogController::class, 'store']);
        Route::delete('/logs/{id}', [FoodLogController::class, 'destroy'])->whereNumber('id');

        // Rekomendasi Gizi Ekonomis (Machine Learning Engine)
        Route::post('/ml/recommend', [MlRecommendationController::class, 'recommend']);
    });
});
