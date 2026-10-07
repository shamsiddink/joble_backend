<?php

use App\Http\Controllers\Api\Me\CvController;
use Illuminate\Support\Facades\Route;

/*
 * Подключить в routes/api.php внутри префикса v1:  require __DIR__.'/cv.php';
 * Все маршруты /me/cvs — только для вошедших пользователей; лимит на автосохранение.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1'])->prefix('me/cvs')->group(function () {
    Route::get('/', [CvController::class, 'index']);
    Route::post('/', [CvController::class, 'store']);
    Route::get('{cv}', [CvController::class, 'show']);
    Route::put('{cv}', [CvController::class, 'update']);
    Route::delete('{cv}', [CvController::class, 'destroy']);
    Route::post('{cv}/duplicate', [CvController::class, 'duplicate']);
    Route::post('{cv}/default', [CvController::class, 'makeDefault']);
    Route::post('{cv}/photo', [CvController::class, 'uploadPhoto']);
});

// Фото по временной подписанной ссылке (её выдаёт CvResource только владельцу)
Route::get('cv-photos/{cv}', [CvController::class, 'photo'])->middleware('signed')->name('cvs.photo');
