<?php
use App\Http\Controllers\Api\PermintaanController;
use Illuminate\Support\Facades\Route;

Route::pattern('permintaan', '[0-9]+');
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/permintaan', [PermintaanController::class, 'index']);
    Route::post('/permintaan', [PermintaanController::class, 'store']);
    Route::get('/permintaan/{permintaan}', [PermintaanController::class, 'show']);
    Route::patch('/permintaan/{permintaan}', [PermintaanController::class, 'update']);
    Route::delete('/permintaan/{permintaan}', [PermintaanController::class, 'destroy']);
});
