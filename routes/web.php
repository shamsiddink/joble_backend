<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\StatusController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ResourceController;
use Illuminate\Support\Facades\Route;

/*
| Корень — страница состояния: ссылки на документацию с админкой и проверка
| подключений. Специально без middleware группы web, чтобы страница открывалась,
| даже когда Redis или база недоступны — по ней и видно, что именно лежит.
*/
Route::get('/', StatusController::class)->withoutMiddleware(['web'])->name('status');

/*
| Админка на Blade: управление банками, компаниями, вакансиями и справочниками.
| Вход по сессии, доступ только пользователям с is_admin.
*/
Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('login', [AuthController::class, 'form'])->middleware('guest')->name('login');
    Route::post('login', [AuthController::class, 'login'])->middleware('guest')->name('login.attempt');

    Route::middleware(['auth', 'admin'])->group(function () {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/', DashboardController::class)->name('dashboard');

        Route::get('{resource}', [ResourceController::class, 'index'])->name('resource.index');
        Route::get('{resource}/create', [ResourceController::class, 'create'])->name('resource.create');
        Route::post('{resource}', [ResourceController::class, 'store'])->name('resource.store');
        Route::get('{resource}/{id}/edit', [ResourceController::class, 'edit'])->name('resource.edit');
        Route::put('{resource}/{id}', [ResourceController::class, 'update'])->name('resource.update');
        Route::delete('{resource}/{id}', [ResourceController::class, 'destroy'])->name('resource.destroy');
        Route::post('{resource}/{id}/{action}', [ResourceController::class, 'action'])->name('resource.action');
    });
});
