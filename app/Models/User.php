<?php

namespace App\Models;

use App\Enums\CompanyRole;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, Notifiable, SoftDeletes;

    protected $fillable = ['email', 'phone', 'password', 'full_name', 'locale'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'is_blocked' => 'boolean',
        ];
    }

    protected function email(): Attribute
    {
        // Почты может не быть: аккаунт через Telegram (почту добавят позже)
        return Attribute::set(fn (?string $value) => $value === null || trim($value) === '' ? null : mb_strtolower(trim($value)));
    }

    public function candidateProfile(): HasOne
    {
        return $this->hasOne(CandidateProfile::class);
    }

    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class, 'tenant_members')->withPivot('role', 'created_at');
    }

    public function cvs(): HasMany
    {
        return $this->hasMany(Cv::class);
    }

    public function resumes(): HasMany
    {
        return $this->hasMany(Resume::class);
    }

    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_members')->withPivot('role', 'created_at');
    }

    public function bookmarkedOffers(): BelongsToMany
    {
        return $this->belongsToMany(Offer::class, 'bookmarks')->withPivot('created_at');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    public function savedSearches(): HasMany
    {
        return $this->hasMany(SavedSearch::class);
    }

    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'candidate_skills')->withPivot('level');
    }

    /** Роль пользователя в компании или null, если он не участник. */
    public function roleIn(Company|int $company): ?CompanyRole
    {
        $companyId = $company instanceof Company ? $company->id : $company;
        $role = $this->companies()->where('companies.id', $companyId)->value('company_members.role');

        return $role ? CompanyRole::from($role) : null;
    }

    public function isMemberOf(Company|int $company): bool
    {
        return $this->roleIn($company) !== null;
    }

    /**
     * Участник ПОДТВЕРЖДЁННОГО банка. Только это даёт доступ к данным кандидатов
     * (отклики, CV, переписка): само членство в неподтверждённой компании — ещё нет.
     */
    public function worksAt(Company|int $company): bool
    {
        $companyId = $company instanceof Company ? $company->id : $company;

        return $this->companies()->where('companies.id', $companyId)->whereNotNull('companies.verified_at')->exists();
    }

    /** Состоит хотя бы в одном подтверждённом банке — доступ к базе резюме и сообщениям работодателя */
    /**
     * Сотрудник банка (в команде хотя бы одного банка): входит только по коду на корпоративную почту.
     * Пароль и соцсети ему закрыты — доступ держится на рабочем ящике: банк отключил почту уволенному,
     * и к нам он тоже больше не войдёт.
     */
    public function isBankStaff(): bool
    {
        return $this->relationLoaded('companies') ? $this->companies->isNotEmpty() : $this->companies()->exists();
    }

    /** Можно ли войти по паролю: пароль задан и это не сотрудник банка */
    public function usesPassword(): bool
    {
        return $this->password !== null && ! $this->isBankStaff();
    }

    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    public function isVerifiedEmployer(): bool
    {
        return $this->companies()->whereNotNull('companies.verified_at')->exists();
    }

    public function canManage(Company|int $company): bool
    {
        return in_array($this->roleIn($company), [CompanyRole::Owner, CompanyRole::Admin], true);
    }
}
