<?php

use App\Http\Controllers\Api\AdminCuratorController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\FeedbackController;
use App\Http\Controllers\Api\FoodController;
use App\Http\Controllers\Api\FoodLogController;
use App\Http\Controllers\Api\FoodModifierController;
use App\Http\Controllers\Api\GuestMealCheckController;
use App\Http\Controllers\Api\MealCheckController;
use App\Http\Controllers\Api\MlRecommendationController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ProfileFavoriteController;
use App\Http\Controllers\Api\ReportController;
use Illuminate\Support\Facades\Route;

Route::pattern('profile', '[0-9]+');
Route::pattern('log', '[0-9]+');
Route::pattern('favorite', '[0-9]+');
Route::pattern('food', '[0-9]+');
Route::pattern('guideline', '[0-9]+');
Route::pattern('feedback', '[0-9]+');

Route::prefix('v1')->middleware('throttle:api')->group(function () {
    // Endpoint Public (Autentikasi & Mode Tamu 2-Tap Tanpa Daftar — v3.0)
    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::get('/guest/featured', [GuestMealCheckController::class, 'featured']);
    Route::post('/guest/meal-check', [GuestMealCheckController::class, 'check']);

    // Endpoint Terproteksi Laravel Sanctum
    Route::middleware('auth:sanctum')->group(function () {
        // Profil Akun & Sesi Pengguna
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::match(['put', 'patch'], '/auth/profile', [AuthController::class, 'updateProfile']);

        // 1 Akun Multi-Profil Keluarga (Standar Pertemuan 4)
        Route::get('/profiles', [ProfileController::class, 'index']);
        Route::post('/profiles', [ProfileController::class, 'store']);
        Route::get('/profiles/{profile}', [ProfileController::class, 'show']);
        Route::patch('/profiles/{profile}', [ProfileController::class, 'update']);
        Route::delete('/profiles/{profile}', [ProfileController::class, 'destroy']);

        // Katalog Makanan Emas, Modifiers & Jelajah "Aman Untukmu"
        Route::get('/foods', [FoodController::class, 'index']);
        Route::get('/foods/safe', [FoodController::class, 'safe']);
        Route::get('/foods/{id}', [FoodController::class, 'show'])->whereNumber('id');
        Route::post('/foods', [FoodController::class, 'store'])->middleware('role:admin');
        Route::get('/modifiers', [FoodModifierController::class, 'index']);

        // Flagship "Cek Sebelum Sendok" (1 Pagar Klinis Tunggal & Lampu Se-Meja Live)
        Route::post('/meal-check', [MealCheckController::class, 'check']);
        Route::post('/meal-check/family-preview', [MealCheckController::class, 'familyPreview']);

        // Catatan Konsumsi Harian (Food Logs) & Pelacak Air
        Route::get('/logs', [FoodLogController::class, 'index']);
        Route::post('/logs', [FoodLogController::class, 'store']);
        Route::patch('/logs/{log}', [FoodLogController::class, 'update']);
        Route::delete('/logs/{id}', [FoodLogController::class, 'destroy'])->whereNumber('id');
        Route::patch('/daily-nutrition/water', [FoodLogController::class, 'updateWater']);

        // Rapor Pola Makan 7 & 30 Hari
        Route::get('/reports/summary', [ReportController::class, 'summary']);

        // Menu Langganan / Rakit Cepat 2-Tap / Quick Add Tersimpan (Standar Pertemuan 4)
        Route::get('/favorites', [ProfileFavoriteController::class, 'index']);
        Route::post('/favorites', [ProfileFavoriteController::class, 'store']);
        Route::get('/favorites/{favorite}', [ProfileFavoriteController::class, 'show']);
        Route::patch('/favorites/{favorite}', [ProfileFavoriteController::class, 'update']);
        Route::delete('/favorites/{favorite}', [ProfileFavoriteController::class, 'destroy']);

        // Rekomendasi Gizi Ekonomis (Machine Learning Engine — Sadar Alergen & CKD)
        Route::post('/ml/recommend', [MlRecommendationController::class, 'recommend']);

        // 3 Titik Feedback Mikro Terstruktur (Nol Teks Bebas Keluhan)
        Route::post('/feedback/menu-suggestions', [FeedbackController::class, 'suggestMenu']);
        Route::post('/feedback/reports', [FeedbackController::class, 'reportIssue']);
        Route::post('/feedback/swap-reactions', [FeedbackController::class, 'swapReaction']);

        // 4 Menu Admin Kurator (role:admin — Safety-Gated Publishing)
        Route::prefix('admin')->middleware('role:admin')->group(function () {
            Route::get('/dashboard', [AdminCuratorController::class, 'dashboard']);
            Route::get('/foods', [AdminCuratorController::class, 'foodsIndex']);
            Route::patch('/foods/{food}', [AdminCuratorController::class, 'updateFood']);
            Route::post('/foods/{food}/publish', [AdminCuratorController::class, 'publishFood']);
            Route::patch('/foods/{food}/hide', [AdminCuratorController::class, 'hideFood']);
            Route::get('/guidelines', [AdminCuratorController::class, 'guidelinesIndex']);
            Route::patch('/guidelines/{guideline}', [AdminCuratorController::class, 'updateGuideline']);
            Route::get('/feedbacks', [AdminCuratorController::class, 'feedbacksIndex']);
            Route::patch('/feedbacks/{feedback}', [AdminCuratorController::class, 'resolveFeedback']);
        });
    });
});
