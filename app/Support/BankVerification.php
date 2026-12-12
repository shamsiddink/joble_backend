<?php

namespace App\Support;

use App\Enums\CompanyStatus;
use App\Models\Company;
use App\Models\CompanyVerification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Общие правила подтверждения банка: отметка «проверенный», закрытие открытых заявок
 * и запрет публиковать вакансии неподтверждённого банка.
 */
class BankVerification
{
    /**
     * Банк подтверждён: компания активна и проверена, открытые заявки закрываются как одобренные.
     * Вызывается и при подтверждении по коду, и модератором (из очереди заявок или кнопкой «Подтвердить» у компании).
     */
    public static function markVerified(Company $company, ?User $reviewer = null, ?string $note = null): void
    {
        DB::transaction(function () use ($company, $reviewer, $note) {
            $company->forceFill(['status' => CompanyStatus::Active, 'verified_at' => now()])->save();

            CompanyVerification::where('company_id', $company->id)
                ->whereIn('status', [CompanyVerification::PENDING_CODE, CompanyVerification::PENDING_REVIEW])
                ->update([
                    'status' => CompanyVerification::APPROVED,
                    'code_hash' => null,
                    'review_note' => $note,
                    'reviewed_by' => $reviewer?->id,
                    'reviewed_at' => now(),
                    'updated_at' => now(),
                ]);
        });
    }

    /**
     * Опубликовать вакансию можно только от подтверждённого банка
     * (выключается JOBFLOW_REQUIRE_VERIFIED_FOR_PUBLISH=false).
     */
    public static function assertCanPublish(?Company $company): void
    {
        if (! config('jobflow.verification.require_for_publish') || $company?->verified_at !== null) {
            return;
        }

        throw ValidationException::withMessages(['company' => [self::text(
            'Vakansiyani eʼlon qilish uchun avval bank tasdiqlanishi kerak (Kabinet → Bankni tasdiqlash).',
            'Вакансию можно опубликовать только после подтверждения банка (Кабинет → Подтверждение банка).',
            'The bank must be verified before the vacancy can be published (Dashboard → Bank verification).',
        )]]);
    }

    /** Текст на языке запроса (Accept-Language → SetLocaleFromHeader) */
    public static function text(string $uz, string $ru, string $en): string
    {
        return match (app()->getLocale()) {
            'uz' => $uz,
            'en' => $en,
            default => $ru,
        };
    }
}
