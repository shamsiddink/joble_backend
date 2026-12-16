<?php

namespace App\Http\Controllers\Api\V1\Employer;

use App\Http\Controllers\Controller;
use App\Models\Bank;
use App\Models\Company;
use App\Models\CompanyVerification;
use App\Models\VerifiedEmailDomain;
use App\Notifications\CompanyVerificationCode;
use App\Services\AuditLogger;
use App\Support\BankVerification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Подтверждение банка работодателем (владелец или администратор компании).
 *  1) Рабочая почта: код на адрес в домене банка. Домен из списка официальных доменов этого банка —
 *     банк подтверждается сразу; другой корпоративный домен — заявка уходит модератору.
 *  2) Ручная проверка: контакт HR для звонка + письмо или доверенность (PDF/JPG/PNG) — решает модератор.
 * Публичные почтовые сервисы (gmail, mail.ru …) не принимаются.
 */
class CompanyVerificationController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** GET /employer/companies/{company}/verification — статус и последняя заявка */
    public function show(Company $company): JsonResponse
    {
        Gate::authorize('update', $company);

        return response()->json(['data' => $this->state($company)]);
    }

    /** POST /employer/companies/{company}/verification/email {email} — отправить код */
    public function sendEmailCode(Request $request, Company $company): JsonResponse
    {
        Gate::authorize('update', $company);
        abort_if($company->verified_at !== null, 409, BankVerification::text(
            'Bank allaqachon tasdiqlangan.', 'Банк уже подтверждён.', 'The bank is already verified.',
        ));

        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:190']]);
        $email = strtolower(trim($data['email']));
        $domain = VerifiedEmailDomain::normalize($email);

        if (in_array($domain, config('jobflow.verification.public_email_domains'), true)) {
            throw ValidationException::withMessages(['email' => [BankVerification::text(
                'Bankning ishchi pochtasini kiriting (masalan, ism@bank.uz). Gmail, Mail.ru kabi pochtalar qabul qilinmaydi.',
                'Укажите рабочую почту банка (например, имя@bank.uz). Gmail, Mail.ru и другие публичные почты не подходят.',
                'Use your bank work e-mail (e.g. name@bank.uz). Public mailboxes such as Gmail are not accepted.',
            )]]);
        }

        // У банка задан официальный домен — почта на другом (в том числе похожем, kapita1bank.uz) не принимается:
        // решение не должно зависеть от внимательности модератора
        $official = VerifiedEmailDomain::where('bank_slug', Bank::slugById($company->bank_id))->pluck('domain')->all();
        if ($official && ! in_array($domain, $official, true)) {
            throw ValidationException::withMessages(['email' => [BankVerification::text(
                'Bu bank uchun faqat rasmiy domendagi pochta qabul qilinadi: @'.implode(', @', $official).'.',
                'Для этого банка подходит только почта на официальном домене: @'.implode(', @', $official).'.',
                'Only e-mail on the official domain is accepted for this bank: @'.implode(', @', $official).'.',
            )]]);
        }

        $code = (string) random_int(100000, 999999);

        $verification = DB::transaction(function () use ($request, $company, $email, $domain, $code) {
            // Новый код отменяет прежний неподтверждённый
            CompanyVerification::where('company_id', $company->id)->where('status', CompanyVerification::PENDING_CODE)->delete();

            $verification = new CompanyVerification([
                'method' => 'corporate_email',
                'status' => CompanyVerification::PENDING_CODE,
                'email' => $email,
                'email_domain' => $domain,
            ]);
            $verification->company_id = $company->id;
            $verification->user_id = $request->user()->id;
            $verification->code_hash = Hash::make($code);
            $verification->code_expires_at = now()->addMinutes(config('jobflow.verification.code_ttl_minutes'));
            $verification->save();

            return $verification;
        });

        Notification::route('mail', $email)->notify(new CompanyVerificationCode($code, $company->name));

        return response()->json(['data' => $verification->toApi()], 201);
    }

    /** POST /employer/companies/{company}/verification/confirm {code} — проверить код */
    public function confirmEmailCode(Request $request, Company $company): JsonResponse
    {
        Gate::authorize('update', $company);
        $data = $request->validate(['code' => ['required', 'digits:6']]);

        $verification = CompanyVerification::where('company_id', $company->id)
            ->where('status', CompanyVerification::PENDING_CODE)
            ->latest('id')
            ->first();

        $invalid = fn (string $uz, string $ru, string $en) => ValidationException::withMessages(['code' => [BankVerification::text($uz, $ru, $en)]]);

        if (! $verification) {
            throw $invalid('Avval kodni soʻrang.', 'Сначала запросите код.', 'Request a code first.');
        }
        if ($verification->code_expires_at?->isPast()) {
            throw $invalid('Kod muddati tugadi. Yangi kod soʻrang.', 'Срок действия кода истёк. Запросите новый.', 'The code has expired. Request a new one.');
        }
        if ($verification->attempts >= config('jobflow.verification.max_attempts')) {
            throw $invalid('Urinishlar tugadi. Yangi kod soʻrang.', 'Попытки закончились. Запросите новый код.', 'Too many attempts. Request a new code.');
        }
        if (! Hash::check($data['code'], (string) $verification->code_hash)) {
            $verification->increment('attempts');
            throw $invalid('Kod notoʻgʻri.', 'Неверный код.', 'Wrong code.');
        }

        // Домен из списка официальных доменов именно этого банка — подтверждаем сразу
        $bankSlug = Bank::slugById($company->bank_id);
        $official = $bankSlug !== null && VerifiedEmailDomain::where('domain', $verification->email_domain)
            ->where('bank_slug', $bankSlug)
            ->exists();

        if ($official) {
            BankVerification::markVerified($company);
            $this->audit->log($request->user(), $company, 'verified.email', ['domain' => $verification->email_domain]);
        } else {
            $verification->forceFill(['status' => CompanyVerification::PENDING_REVIEW, 'code_hash' => null])->save();
            $this->audit->log($request->user(), $company, 'verification.requested', ['method' => 'corporate_email']);
        }

        return response()->json(['data' => $this->state($company->refresh())]);
    }

    /** POST /employer/companies/{company}/verification/manual (multipart) — заявка модератору */
    public function requestManual(Request $request, Company $company): JsonResponse
    {
        Gate::authorize('update', $company);
        abort_if($company->verified_at !== null, 409, BankVerification::text(
            'Bank allaqachon tasdiqlangan.', 'Банк уже подтверждён.', 'The bank is already verified.',
        ));

        $data = $request->validate([
            'contact_name' => ['required', 'string', 'max:150'],
            'contact_phone' => ['required', 'string', 'max:40', 'regex:/^\+?[0-9 ()-]{9,20}$/'],
            'note' => ['nullable', 'string', 'max:1000'],
            'document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $verification = new CompanyVerification([
            'method' => 'manual',
            'status' => CompanyVerification::PENDING_REVIEW,
            'contact_name' => $data['contact_name'],
            'contact_phone' => $data['contact_phone'],
            'note' => $data['note'] ?? null,
        ]);
        $verification->company_id = $company->id;
        $verification->user_id = $request->user()->id;
        if ($request->hasFile('document')) {
            // Приватный диск: файл не доступен по ссылке, скачать может только модератор из /admin
            $verification->document_path = $request->file('document')->store("verifications/{$company->id}", 'local');
        }
        $verification->save();
        $this->audit->log($request->user(), $company, 'verification.requested', ['method' => 'manual']);

        return response()->json(['data' => $verification->toApi()], 201);
    }

    private function state(Company $company): array
    {
        $latest = CompanyVerification::where('company_id', $company->id)->latest('id')->first();

        return [
            'company_id' => $company->id,
            'is_verified' => $company->verified_at !== null,
            'verified_at' => $company->verified_at?->toIso8601String(),
            'request' => $latest?->toApi(),
        ];
    }
}
