<?php

namespace App\Models;

use App\Enums\CompanyRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Участник команды банка — строка company_members как отдельная запись для раздела
 * «Команды банков» в /admin: администратор площадки видит, кто в команде, меняет роль и убирает человека.
 * В остальном коде команда читается через Company::members() и User::companies().
 */
class CompanyMember extends Model
{
    public const ROLE_LABELS = CompanyInvitation::ROLE_LABELS;

    public const UPDATED_AT = null;

    protected $table = 'company_members';

    protected function casts(): array
    {
        return ['role' => CompanyRole::class, 'created_at' => 'datetime'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // ---- Колонки таблицы в /admin

    public function getMemberNameAttribute(): string
    {
        return $this->user?->full_name ?? '—';
    }

    public function getEmailAttribute(): string
    {
        return $this->user?->email ?? '—';
    }

    public function getRoleLabelAttribute(): string
    {
        return self::ROLE_LABELS[$this->role->value] ?? $this->role->value;
    }

    public function getLastLoginAttribute(): mixed
    {
        return $this->user?->last_login_at;
    }
}
