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
use App\Http\Controllers\Api\V1\ResumeController;
use App\Http\Controllers\Api\V1\TenantController;
use Illuminate\Support\Facades\Route;

/*
| Все маршруты имеют префикс /api/v1 (bootstrap/app.php).
| Авторизация: заголовок Authorization: Bearer <token> (Laravel Sanctum).
*/

Route::pattern('offer', '[0-9a-fA-F-]{36}');       // public_id (uuid)
Route::pattern('notification', '[0-9a-fA-F-]{36}');
Route::pattern('resume', '[0-9a-fA-F-]{36}');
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

Route::get('resumes/{resume}', [ResumeController::class, 'show'])->name('resumes.show');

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

        // Конструктор резюме
        Route::get('resumes', [Me\ResumeController::class, 'index'])->name('resumes.index');
        Route::post('resumes', [Me\ResumeController::class, 'store'])->name('resumes.store');
        Route::get('resumes/{resume}', [Me\ResumeController::class, 'show'])->name('resumes.show');
        Route::put('resumes/{resume}', [Me\ResumeController::class, 'update'])->name('resumes.update');
        Route::delete('resumes/{resume}', [Me\ResumeController::class, 'destroy'])->name('resumes.destroy');
        Route::post('resumes/{resume}/publish', [Me\ResumeController::class, 'publish'])->name('resumes.publish');
        Route::post('resumes/{resume}/hide', [Me\ResumeController::class, 'hide'])->name('resumes.hide');
        Route::post('resumes/{resume}/files', [Me\ResumeController::class, 'uploadFile'])->name('resumes.files');

        // Рабочие пространства пользователя
        Route::get('tenants', [TenantController::class, 'index'])->name('tenants.index');
        Route::post('tenants', [TenantController::class, 'store'])->name('tenants.store');

        Route::get('notifications', [Me\NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read-all', [Me\NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('notifications/{notification}/read', [Me\NotificationController::class, 'read'])->name('notifications.read');
    });

    // Кабинет работодателя
    Route::prefix('employer')->name('employer.')->middleware('tenant')->where(['company' => '[0-9]+'])->group(function () {
        // Текущее рабочее пространство и его участники
        Route::get('tenant', [TenantController::class, 'current'])->name('tenant.show');
        Route::put('tenant', [TenantController::class, 'update'])->name('tenant.update');
        Route::get('tenant/members', [TenantController::class, 'members'])->name('tenant.members');
        Route::post('tenant/members', [TenantController::class, 'addMember'])->name('tenant.members.store');
        Route::delete('tenant/members/{user}', [TenantController::class, 'removeMember'])->name('tenant.members.destroy');

        // База резюме
        Route::get('resumes', [Employer\ResumeSearchController::class, 'index'])->name('resumes.index');
        Route::get('resumes/{resume}', [Employer\ResumeSearchController::class, 'show'])->name('resumes.show');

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
