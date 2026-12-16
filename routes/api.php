<?php

use App\Http\Controllers\Api\V1\Admin;
use App\Http\Controllers\Api\V1\Admin\AuditLogController;
use App\Http\Controllers\Api\V1\Admin\ModerationController;
use App\Http\Controllers\Api\V1\ApplyController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BankRequestController;
use App\Http\Controllers\Api\V1\BankController;
use App\Http\Controllers\Api\V1\ChatController;
use App\Http\Controllers\Api\V1\CompanyController;
use App\Http\Controllers\Api\V1\DictionaryController;
use App\Http\Controllers\Api\V1\Employer;
use App\Http\Controllers\Api\V1\Me;
use App\Http\Controllers\Api\V1\OfferController;
use App\Http\Controllers\Api\V1\OfferReportController;
use App\Http\Controllers\Api\V1\SocialAuthController;
use App\Http\Controllers\Api\V1\InterviewController;
use App\Http\Controllers\Api\V1\InvitationController;
use App\Http\Controllers\Api\V1\ResumeController;
use App\Http\Controllers\Api\V1\StatsController;
use App\Http\Controllers\Api\V1\ScreeningController;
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
Route::pattern('report', '[0-9]+');
Route::pattern('verification', '[0-9]+');
Route::pattern('domain', '[0-9]+');

// ---------- Публичная часть ----------
// Вход по коду на почту: сначала узнать способ входа, затем код (сотрудники банков — только так)
Route::prefix('auth')->middleware('throttle:auth-code')->group(function () {
    // Вход соискателей через соцсети (App\Services\Auth\SocialLogin)
    Route::get('social/providers', [SocialAuthController::class, 'providers'])->name('auth.social.providers');
    Route::get('social/{provider}/redirect', [SocialAuthController::class, 'redirect'])->whereIn('provider', ['google', 'github', 'apple'])->name('auth.social.redirect');
    Route::match(['get', 'post'], 'social/{provider}/callback', [SocialAuthController::class, 'callback'])->whereIn('provider', ['google', 'github', 'apple'])->name('auth.social.callback');
    Route::post('social/exchange', [SocialAuthController::class, 'exchange'])->name('auth.social.exchange');
    Route::post('social/telegram', [SocialAuthController::class, 'telegram'])->name('auth.social.telegram');
    Route::post('identify', [AuthController::class, 'identify'])->name('auth.identify');
    Route::post('code/send', [AuthController::class, 'sendCode'])->name('auth.code.send');
    Route::post('code/verify', [AuthController::class, 'verifyCode'])->name('auth.code.verify');
});

Route::prefix('auth')->middleware('throttle:auth')->group(function () {
    Route::post('register', [AuthController::class, 'register'])->name('auth.register');
    Route::post('login', [AuthController::class, 'login'])->name('auth.login');

    // Восстановление пароля: письмо со ссылкой на /reset-password во фронтенде
    Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->name('auth.forgot-password');
    Route::post('reset-password', [AuthController::class, 'resetPassword'])->name('auth.reset-password');
});

/*
| Публичные GET: ответы одинаковы для всех гостей, поэтому уходят с ETag и s-maxage —
| повторный запрос закрывается как 304, а nginx или CDN отдаёт их вообще без PHP.
*/
Route::middleware('public-cache:300')->group(function () {
    Route::get('push-key', [Me\PushController::class, 'key'])->name('push.key');


    Route::get('banks', [BankController::class, 'index'])->name('banks.index');
    Route::get('banks/{bank}/logo', [BankController::class, 'logo'])->name('banks.logo');
    Route::get('banks/{bank}', [BankController::class, 'show'])->name('banks.show');

    Route::get('categories', [DictionaryController::class, 'categories'])->name('categories.index');
    Route::get('regions', [DictionaryController::class, 'regions'])->name('regions.index');
    Route::get('skills', [DictionaryController::class, 'skills'])->name('skills.index');
    Route::get('dictionaries', [DictionaryController::class, 'dictionaries'])->name('dictionaries');
    Route::get('plans', [DictionaryController::class, 'plans'])->name('plans.index');

    Route::get('offers', [OfferController::class, 'index'])->name('offers.index');
    Route::get('offers/facets', [OfferController::class, 'facets'])->name('offers.facets');
    Route::get('offers/map', [OfferController::class, 'map'])->name('offers.map');
    Route::get('offers/{offer}', [OfferController::class, 'show'])->name('offers.show');
    Route::get('offers/{offer}/screening', [ScreeningController::class, 'show'])->name('offers.screening');
    Route::post('offers/{offer}/apply', [ApplyController::class, 'store'])->middleware('throttle:apply')->name('offers.apply');

    Route::get('resumes/{resume}', [ResumeController::class, 'show'])->name('resumes.show');

/*
| Потоки сообщений (Server-Sent Events). EventSource не умеет слать заголовки,
| поэтому токен можно передать параметром ?token=… — его подставит token-query.
*/
Route::middleware(['token-query', 'auth:sanctum', 'active'])->group(function () {
    Route::get('me/conversations/{conversation}/stream', [ChatController::class, 'stream'])->name('me.conversations.stream');
    Route::get('employer/conversations/{conversation}/stream', [ChatController::class, 'stream'])
        ->middleware('bank')->name('employer.conversations.stream');
});

// Истории собеседований и индекс прозрачности банков
Route::get('companies/{company:slug}/interviews', [InterviewController::class, 'index'])->name('companies.interviews');
Route::post('companies/{company:slug}/interviews', [InterviewController::class, 'store'])
    ->middleware('auth:sanctum')->name('companies.interviews.store');
Route::get('stats/banks', [StatsController::class, 'banks'])->name('stats.banks');

    Route::get('companies', [CompanyController::class, 'index'])->name('companies.index');
    Route::get('companies/{company:slug}', [CompanyController::class, 'show'])->name('companies.show');
    Route::get('companies/{company:slug}/logo', [CompanyController::class, 'logo'])->name('files.logo');
});

// Приглашение в команду банка (ссылка из письма): открыть может и гость
Route::get('invitations/{token}', [InvitationController::class, 'show'])
    ->middleware('throttle:60,10,invitation-show')->name('invitations.show');
Route::post('invitations/{token}/accept', [InvitationController::class, 'accept'])
    ->middleware('throttle:20,10,invitation-accept')->name('invitations.accept');

// Заявка банка на подключение — вместо самостоятельной регистрации банка
Route::post('bank-requests', [BankRequestController::class, 'store'])
    ->middleware('throttle:5,60,bank-request')->name('bank-requests.store');

// Документ из заявки на проверку банка: админ открывает его в новой вкладке по подписанной ссылке
// из списка /admin/company-verifications (document_url, живёт 30 минут)
Route::get('admin/company-verifications/{verification}/document', [Admin\VerificationController::class, 'document'])
    ->middleware('signed')->name('admin.verifications.document');

// ---------- Требуется токен ----------
Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

    // Жалоба кандидата на вакансию → /admin/reports
    Route::post('offers/{offer}/report', [OfferReportController::class, 'store'])
        ->middleware('throttle:10,60,offer-report')->name('offers.report');
    Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
    Route::delete('me', [Me\AccountController::class, 'destroy'])
        ->middleware('throttle:5,10,delete-account')->name('me.destroy');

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

        // Анонимный режим кандидата
        Route::get('privacy', [Me\PrivacyController::class, 'show'])->name('privacy.show');
        Route::put('privacy', [Me\PrivacyController::class, 'update'])->name('privacy.update');

        Route::post('applications/{application}/reveal', [Me\ApplicationController::class, 'reveal'])->name('applications.reveal');

        // Чат кандидата с работодателями
        Route::get('conversations', [ChatController::class, 'index'])->name('conversations.index');
        Route::get('conversations/unread', [ChatController::class, 'unread'])->name('conversations.unread');
        Route::get('conversations/{conversation}/messages', [ChatController::class, 'messages'])->name('conversations.messages');
        Route::post('conversations/{conversation}/messages', [ChatController::class, 'store'])->name('conversations.messages.store');

        // Уведомления браузера
        Route::post('push-subscriptions', [Me\PushController::class, 'store'])->name('push.store');
        Route::delete('push-subscriptions', [Me\PushController::class, 'destroy'])->name('push.destroy');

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

        // Данные кандидатов — только сотрудникам подтверждённого банка (middleware bank)
        Route::middleware('bank')->group(function () {
            // Сообщения в кабинете работодателя — те же ветки, что у кандидата
            Route::get('conversations', [ChatController::class, 'index'])->name('conversations.index');
            Route::get('conversations/unread', [ChatController::class, 'unread'])->name('conversations.unread');
            Route::get('conversations/{conversation}/messages', [ChatController::class, 'messages'])->name('conversations.messages');
            Route::post('conversations/{conversation}/messages', [ChatController::class, 'store'])->name('conversations.messages.store');

            // База резюме
            Route::get('resumes', [Employer\ResumeSearchController::class, 'index'])->name('resumes.index');
            Route::get('resumes/{resume}', [Employer\ResumeSearchController::class, 'show'])->name('resumes.show');

            Route::get('offers/{offer}/applications', [Employer\ApplicationController::class, 'index'])->name('offers.applications');
            Route::get('applications/{application}', [Employer\ApplicationController::class, 'show'])->name('applications.show');
            Route::patch('applications/{application}', [Employer\ApplicationController::class, 'update'])->name('applications.update');
            Route::get('applications/{application}/cv', [Employer\ApplicationController::class, 'cv'])->name('applications.cv');
        });

        Route::get('companies', [Employer\CompanyController::class, 'index'])->name('companies.index');
        Route::post('companies', [Employer\CompanyController::class, 'store'])->name('companies.store');
        Route::get('companies/{company}', [Employer\CompanyController::class, 'show'])->name('companies.show');
        Route::put('companies/{company}', [Employer\CompanyController::class, 'update'])->name('companies.update');
        Route::post('companies/{company}/logo', [Employer\CompanyController::class, 'uploadLogo'])->name('companies.logo');
        Route::get('companies/{company}/members', [Employer\CompanyController::class, 'members'])->name('companies.members');

        // Подтверждение банка: код на рабочую почту или ручная проверка модератором
        Route::get('companies/{company}/verification', [Employer\CompanyVerificationController::class, 'show'])->name('companies.verification');
        Route::post('companies/{company}/verification/email', [Employer\CompanyVerificationController::class, 'sendEmailCode'])
            ->middleware('throttle:5,10,verify-email')->name('companies.verification.email');
        Route::post('companies/{company}/verification/confirm', [Employer\CompanyVerificationController::class, 'confirmEmailCode'])
            ->middleware('throttle:10,10,verify-code')->name('companies.verification.confirm');
        Route::post('companies/{company}/verification/manual', [Employer\CompanyVerificationController::class, 'requestManual'])
            ->middleware('throttle:5,60,verify-manual')->name('companies.verification.manual');
        Route::post('companies/{company}/members', [Employer\CompanyController::class, 'addMember'])->name('companies.members.store');

        // Приглашения в команду банка: нового сотрудника добавляет только приглашение на рабочую почту
        Route::get('companies/{company}/invitations', [Employer\CompanyInvitationController::class, 'index'])->name('companies.invitations');
        Route::post('companies/{company}/invitations', [Employer\CompanyInvitationController::class, 'store'])
            ->middleware('throttle:20,60,team-invite')->name('companies.invitations.store');
        Route::delete('companies/{company}/invitations/{invitation}', [Employer\CompanyInvitationController::class, 'destroy'])
            ->whereNumber('invitation')->name('companies.invitations.destroy');
        Route::delete('companies/{company}/members/{user}', [Employer\CompanyController::class, 'removeMember'])->name('companies.members.destroy');

        // Подписка рабочего пространства
        Route::get('subscription', [Employer\SubscriptionController::class, 'show'])->name('subscription.show');
        Route::post('subscription', [Employer\SubscriptionController::class, 'store'])->name('subscription.store');
        Route::get('subscription/invoices', [Employer\SubscriptionController::class, 'invoices'])->name('subscription.invoices');
        Route::post('subscription/cancel', [Employer\SubscriptionController::class, 'cancel'])->name('subscription.cancel');
        Route::post('subscription/resume', [Employer\SubscriptionController::class, 'resume'])->name('subscription.resume');
        Route::delete('subscription/scheduled-change', [Employer\SubscriptionController::class, 'destroyScheduledChange'])
            ->name('subscription.scheduled-change.destroy');
        Route::post('subscription/invoices/{invoice}/paid', [Employer\SubscriptionController::class, 'markPaid'])
            ->name('subscription.invoices.paid');

        Route::put('offers/{offer}/screening', [ScreeningController::class, 'update'])->name('offers.screening.update');
        Route::get('offers', [Employer\OfferController::class, 'index'])->name('offers.index');
        Route::post('offers', [Employer\OfferController::class, 'store'])->name('offers.store');
        Route::get('offers/{offer}', [Employer\OfferController::class, 'show'])->name('offers.show');
        Route::put('offers/{offer}', [Employer\OfferController::class, 'update'])->name('offers.update');
        Route::delete('offers/{offer}', [Employer\OfferController::class, 'destroy'])->name('offers.destroy');
        Route::post('offers/{offer}/transition', [Employer\OfferController::class, 'transition'])->name('offers.transition');
        Route::get('offers/{offer}/stats', [Employer\OfferController::class, 'stats'])->name('offers.stats');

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

        // Админ-панель сайта (/admin на фронтенде)
        Route::get('stats', [Admin\AdminPanelController::class, 'stats'])->name('stats');
        Route::get('offers/{offer}', [Admin\AdminPanelController::class, 'offer'])->name('offers.show');
        Route::get('companies', [Admin\AdminPanelController::class, 'companies'])->name('companies.index');
        Route::get('companies/{company}', [Admin\AdminPanelController::class, 'company'])->name('companies.show');
        Route::post('companies/{company}/unblock', [Admin\AdminPanelController::class, 'unblockCompany'])->name('companies.unblock');
        Route::get('users', [Admin\AdminPanelController::class, 'users'])->name('users.index');
        Route::post('users/{user}/block', [Admin\AdminPanelController::class, 'blockUser'])->name('users.block');
        Route::post('users/{user}/unblock', [Admin\AdminPanelController::class, 'unblockUser'])->name('users.unblock');

        Route::get('reports', [Admin\ReportController::class, 'index'])->name('reports.index');
        Route::post('reports/{report}/resolve', [Admin\ReportController::class, 'resolve'])->name('reports.resolve');

        Route::get('company-verifications', [Admin\VerificationController::class, 'index'])->name('verifications.index');
        Route::post('company-verifications/{verification}/approve', [Admin\VerificationController::class, 'approve'])->name('verifications.approve');
        Route::post('company-verifications/{verification}/reject', [Admin\VerificationController::class, 'reject'])->name('verifications.reject');
        Route::get('verified-domains', [Admin\VerificationController::class, 'domains'])->name('domains.index');
        Route::post('verified-domains', [Admin\VerificationController::class, 'addDomain'])->name('domains.store');
        Route::delete('verified-domains/{domain}', [Admin\VerificationController::class, 'removeDomain'])->name('domains.destroy');

        // Подключение банков: заявки с сайта, приглашения в команды, команды банков
        Route::get('bank-requests', [Admin\BankConnectionController::class, 'requests'])->name('bank-requests.index');
        Route::patch('bank-requests/{bankRequest}', [Admin\BankConnectionController::class, 'updateRequest'])->whereNumber('bankRequest')->name('bank-requests.update');
        Route::delete('bank-requests/{bankRequest}', [Admin\BankConnectionController::class, 'destroyRequest'])->whereNumber('bankRequest')->name('bank-requests.destroy');
        Route::get('invitations', [Admin\BankConnectionController::class, 'invitationList'])->name('invitations.index');
        Route::post('invitations', [Admin\BankConnectionController::class, 'invite'])->name('invitations.store');
        Route::post('invitations/{invitation}/revoke', [Admin\BankConnectionController::class, 'revoke'])->whereNumber('invitation')->name('invitations.revoke');
        Route::get('members', [Admin\BankConnectionController::class, 'members'])->name('members.index');
        Route::patch('members/{member}', [Admin\BankConnectionController::class, 'updateMember'])->whereNumber('member')->name('members.update');
        Route::delete('members/{member}', [Admin\BankConnectionController::class, 'removeMember'])->whereNumber('member')->name('members.destroy');
        Route::patch('companies/{company}/seats', [Admin\BankConnectionController::class, 'seats'])->name('companies.seats');

        // Разделы админки :8080 (AdminRegistry) для /admin на сайте: справочники, данные, полное редактирование
        Route::get('resources', [Admin\ResourceApiController::class, 'index'])->name('resources.index');
        Route::prefix('resources/{resource}')->where(['resource' => '[a-z-]+'])->name('resources.')->group(function () {
            Route::get('schema', [Admin\ResourceApiController::class, 'schema'])->name('schema');
            Route::get('/', [Admin\ResourceApiController::class, 'list'])->name('list');
            Route::post('/', [Admin\ResourceApiController::class, 'store'])->name('store');
            Route::get('{id}', [Admin\ResourceApiController::class, 'show'])->whereNumber('id')->name('show');
            Route::post('{id}', [Admin\ResourceApiController::class, 'update'])->whereNumber('id')->name('update');
            Route::delete('{id}', [Admin\ResourceApiController::class, 'destroy'])->whereNumber('id')->name('destroy');
            Route::post('{id}/actions/{action}', [Admin\ResourceApiController::class, 'action'])->whereNumber('id')->where('action', '[a-z_]+')->name('action');
        });
    });
});

// CV кандидата: /me/cvs (модуль backend/cv-module из поставки фронтенда)
require __DIR__.'/cv.php';
