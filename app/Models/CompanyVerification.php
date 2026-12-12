<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Заявка на подтверждение банка (см. миграцию create_company_verifications).
 * Код хранится только хэшем, документ — на приватном диске; наружу они не отдаются.
 */
class CompanyVerification extends Model
{
    public const PENDING_CODE = 'pending_code';
    public const PENDING_REVIEW = 'pending_review';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    public const STATUS_LABELS = [
        self::PENDING_CODE => 'Ждёт код из письма',
        self::PENDING_REVIEW => 'Ждёт решения',
        self::APPROVED => 'Подтверждён',
        self::REJECTED => 'Отклонён',
    ];

    protected $fillable = ['method', 'status', 'email', 'email_domain', 'contact_name', 'contact_phone', 'note', 'review_note'];

    protected $hidden = ['code_hash', 'document_path'];

    protected function casts(): array
    {
        return [
            'code_expires_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** Колонки списка в /admin: способ и наличие документа по-русски */
    public function getMethodLabelAttribute(): string
    {
        return $this->method === 'manual' ? 'Вручную' : 'Почта';
    }

    /** Рабочая почта (способ «почта») или «имя, телефон» контакта HR (ручная проверка) */
    public function getContactAttribute(): string
    {
        return $this->email ?? collect([$this->contact_name, $this->contact_phone])->filter()->implode(', ');
    }

    public function getHasDocumentAttribute(): bool
    {
        return (bool) $this->document_path;
    }

    /** Какие кнопки показывать в списке /admin: решение — только по открытой заявке, файл — если приложен */
    public function adminActionVisible(string $action): bool
    {
        return match ($action) {
            'approve', 'reject' => in_array($this->status, [self::PENDING_REVIEW, self::PENDING_CODE], true),
            'document' => (bool) $this->document_path,
            default => true,
        };
    }

    /** Ответ API без секретов */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'company_id' => $this->company_id,
            'method' => $this->method,
            'status' => $this->status,
            'email' => $this->email,
            'email_domain' => $this->email_domain,
            'contact_name' => $this->contact_name,
            'contact_phone' => $this->contact_phone,
            'has_document' => (bool) $this->document_path,
            'note' => $this->note,
            'review_note' => $this->review_note,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
