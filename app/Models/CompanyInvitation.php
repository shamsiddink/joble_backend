<?php

namespace App\Models;

use App\Enums\CompanyRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Приглашение в команду банка (см. миграцию create_company_invitations и App\Services\TeamInvitations).
 * Сам токен из ссылки нигде не хранится — только его sha256.
 */
class CompanyInvitation extends Model
{
    public const STATUS_LABELS = [
        'pending' => 'Ждёт ответа',
        'accepted' => 'Принято',
        'revoked' => 'Отозвано',
        'expired' => 'Срок истёк',
    ];

    public const ROLE_LABELS = [
        'owner' => 'Владелец',
        'admin' => 'Администратор банка',
        'recruiter' => 'Рекрутер',
    ];

    protected $fillable = ['company_id', 'email', 'role'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'role' => CompanyRole::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /** Ещё можно принять: не принято, не отозвано и срок не истёк */
    public function scopePending(Builder $query): Builder
    {
        return $query->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    public static function findByToken(string $token): ?self
    {
        return static::where('token_hash', hash('sha256', $token))->first();
    }

    /** pending | accepted | revoked | expired */
    public function getStatusAttribute(): string
    {
        return match (true) {
            $this->accepted_at !== null => 'accepted',
            $this->revoked_at !== null => 'revoked',
            $this->expires_at->isPast() => 'expired',
            default => 'pending',
        };
    }

    // ---- Для таблицы в /admin

    public function getRoleLabelAttribute(): string
    {
        return self::ROLE_LABELS[$this->role->value] ?? $this->role->value;
    }

    public function getInviterNameAttribute(): string
    {
        return $this->inviter?->full_name ?? '—';
    }

    /** Кнопка «Отозвать» в админке — только у приглашения, которое ещё ждёт ответа */
    public function adminActionVisible(string $action): bool
    {
        return $action !== 'revoke' || $this->status === 'pending';
    }
}
