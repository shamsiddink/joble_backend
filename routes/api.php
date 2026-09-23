<?php

use App\Http\Controllers\Api\V1\Admin\AuditLogController;
use App\Http\Controllers\Api\V1\Admin\ModerationController;
use App\Http\Controllers\Api\V1\ApplyController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CompanyController;
use App\Http\Controllers\Api\V1\DictionaryController;
use App\Http\Controllers\Api\V1\Employer;
use App\Http\Controllers\Api\V1\Me;
use App\Http\Controllers\Api\V1\OfferController;
use Illuminate\Support\Facades\Route;

/*
| Все маршруты имеют префикс /api/v1 (bootstrap/app.php).
| Авторизация: заголовок Authorization: Bearer <token> (Laravel Sanctum).
*/

Route::pattern('offer', '[0-9a-fA-F-]{36}');       // public_id (uuid)
Route::pattern('notification', '[0-9a-fA-F-]{36}');
Route::pattern('application', '[0-9]+');
Route::pattern('savedSearch', '[0-9]+');
Route::pattern('user', '[0-9]+');

// ---------- Публичная часть ----------
Route::prefix('auth')->middleware('throttle:auth')->group(function () {
    Route::post('register', [AuthController::class, 'register'])->name('auth.register');
    Route::post('login', [AuthController::class, 'login'])->name('auth.login');
});

Route::get('categories', [DictionaryController::class, 'categories'])->name('categories.index');
Route::get('regions', [DictionaryController::class, 'regions'])->name('regions.index');
Route::get('skills', [DictionaryController::class, 'skills'])->name('skills.index');
Route::get('dictionaries', [DictionaryController::class, 'dictionaries'])->name('dictionaries');
Route::get('plans', [DictionaryController::class, 'plans'])->name('plans.index');

Route::get('offers', [OfferController::class, 'index'])->name('offers.index');
Route::get('offers/facets', [OfferController::class, 'facets'])->name('offers.facets');
Route::get('offers/map', [OfferController::class, 'map'])->name('offers.map');
Route::get('offers/{offer}', [OfferController::class, 'show'])->name('offers.show');
Route::post('offers/{offer}/apply', [ApplyController::class, 'store'])->middleware('throttle:apply')->name('offers.apply');

Route::get('companies/{company:slug}', [CompanyController::class, 'show'])->name('companies.show');
Route::get('companies/{company:slug}/logo', [CompanyController::class, 'logo'])->name('files.logo');

// ---------- Требуется токен ----------
Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
    Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');

    // Кабинет кандидата
    Route::prefix('me')->name('me.')->group(function () {
        Route::get('profile', [Me\ProfileController::class, 'show'])->name('profile.show');
        Route::put('profile', [Me\ProfileController::class, 'update'])->name('profile.update');
        Route::post('profile/cv', [Me\ProfileController::class, 'uploadCv'])->name('profile.cv');

        Route::get('bookmarks', [Me\BookmarkController::class, 'index'])->name('bookmarks.index');
        Route::put('bookmarks/{offer}', [Me\BookmarkController::class, 'store'])->name('bookmarks.store');
        Route::delete('bookmarks/{offer}', [Me\BookmarkController::class, 'destroy'])->name('bookmarks.destroy');

        Route::get('applications', [Me\ApplicationController::class, 'index'])->name('applications.index');
        Route::post('applications/{application}/withdraw', [Me\ApplicationController::class, 'withdraw'])->name('applications.withdraw');

        Route::apiResource('saved-searches', Me\SavedSearchController::class)->except('show')
            ->parameters(['saved-searches' => 'savedSearch']);

        Route::get('notifications', [Me\NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read-all', [Me\NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('notifications/{notification}/read', [Me\NotificationController::class, 'read'])->name('notifications.read');
    });

    // Кабинет работодателя
    Route::prefix('employer')->name('employer.')->where(['company' => '[0-9]+'])->group(function () {
        Route::get('companies', [Employer\CompanyController::class, 'index'])->name('companies.index');
        Route::post('companies', [Employer\CompanyController::class, 'store'])->name('companies.store');
        Route::get('companies/{company}', [Employer\CompanyController::class, 'show'])->name('companies.show');
        Route::put('companies/{company}', [Employer\CompanyController::class, 'update'])->name('companies.update');
        Route::post('companies/{company}/logo', [Employer\CompanyController::class, 'uploadLogo'])->name('companies.logo');
        Route::get('companies/{company}/members', [Employer\CompanyController::class, 'members'])->name('companies.members');
        Route::post('companies/{company}/members', [Employer\CompanyController::class, 'addMember'])->name('companies.members.store');
        Route::delete('companies/{company}/members/{user}', [Employer\CompanyController::class, 'removeMember'])->name('companies.members.destroy');

        Route::get('offers', [Employer\OfferController::class, 'index'])->name('offers.index');
        Route::post('offers', [Employer\OfferController::class, 'store'])->name('offers.store');
        Route::get('offers/{offer}', [Employer\OfferController::class, 'show'])->name('offers.show');
        Route::put('offers/{offer}', [Employer\OfferController::class, 'update'])->name('offers.update');
        Route::delete('offers/{offer}', [Employer\OfferController::class, 'destroy'])->name('offers.destroy');
        Route::post('offers/{offer}/transition', [Employer\OfferController::class, 'transition'])->name('offers.transition');
        Route::get('offers/{offer}/stats', [Employer\OfferController::class, 'stats'])->name('offers.stats');
        Route::get('offers/{offer}/applications', [Employer\ApplicationController::class, 'index'])->name('offers.applications');

        Route::get('applications/{application}', [Employer\ApplicationController::class, 'show'])->name('applications.show');
        Route::patch('applications/{application}', [Employer\ApplicationController::class, 'update'])->name('applications.update');
        Route::get('applications/{application}/cv', [Employer\ApplicationController::class, 'cv'])->name('applications.cv');

        Route::get('orders', [Employer\OrderController::class, 'index'])->name('orders.index');
        Route::post('orders', [Employer\OrderController::class, 'store'])->name('orders.store');
    });

    // Админка
    Route::prefix('admin')->name('admin.')->middleware('admin')->where(['company' => '[0-9]+'])->group(function () {
        Route::get('offers', [ModerationController::class, 'offers'])->name('offers.index');
        Route::post('offers/{offer}/approve', [ModerationController::class, 'approve'])->name('offers.approve');
        Route::post('offers/{offer}/reject', [ModerationController::class, 'reject'])->name('offers.reject');
        Route::post('companies/{company}/verify', [ModerationController::class, 'verifyCompany'])->name('companies.verify');
        Route::post('companies/{company}/block', [ModerationController::class, 'blockCompany'])->name('companies.block');
        Route::get('audit-log', [AuditLogController::class, 'index'])->name('audit-log.index');
    });
});
