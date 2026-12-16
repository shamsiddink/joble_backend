<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use App\Enums\ApplyMethod;
use App\Enums\ExperienceLevel;
use App\Enums\OfferStatus;
use App\Enums\WorkMode;
use App\Enums\WorkType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Offer extends Model
{
    use BelongsToTenant, HasUuids, SoftDeletes;

    protected $fillable = [
        'slug', 'category_id', 'title', 'description', 'experience_level', 'work_mode', 'work_type',
        'apply_method', 'apply_url', 'apply_email',
        // Подробности вакансии
        'responsibilities', 'requirements', 'nice_to_have', 'benefits', 'languages', 'interview_steps',
        'work_schedule', 'hours_per_week', 'probation_months', 'vacancies_count', 'team_size',
        'education_level', 'travel_required', 'accepts_students', 'accepts_disabled',
        // Контакт рекрутера и кому его показывать
        'recruiter_name', 'recruiter_phone', 'recruiter_telegram', 'contact_visibility',
    ];

    // search_vector — служебная колонка поиска, наружу не отдаём
    protected $hidden = ['search_vector'];

    protected function casts(): array
    {
        return [
            'experience_level' => ExperienceLevel::class,
            'work_mode' => WorkMode::class,
            'work_type' => WorkType::class,
            'status' => OfferStatus::class,
            'apply_method' => ApplyMethod::class,
            'featured_until' => 'datetime',
            'published_at' => 'datetime',
            'expires_at' => 'datetime',
            'benefits' => 'array',
            'languages' => 'array',
            'interview_steps' => 'array',
            'screening_questions' => 'array',
            'promotion_perks' => 'array',
            'accepts_students' => 'boolean',
            'is_featured' => 'boolean',
            'accepts_disabled' => 'boolean',
            'salary_min_uzs' => 'integer',
            'salary_max_uzs' => 'integer',
        ];
    }

    /** UUID генерируется для public_id, первичный ключ остаётся bigint. */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function bank(): BelongsTo
    {
        return $this->belongsTo(Bank::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Жалобы кандидатов на вакансию */
    public function reports(): HasMany
    {
        return $this->hasMany(OfferReport::class);
    }

    public function salaries(): HasMany
    {
        return $this->hasMany(OfferSalary::class)->orderBy('employment_type_id');
    }

    public function locations(): HasMany
    {
        return $this->hasMany(OfferLocation::class)->orderByDesc('is_primary')->orderBy('id');
    }

    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'offer_skills')
            ->withPivot('level', 'is_required', 'sort')
            ->orderByPivot('sort');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('offers.status', OfferStatus::Published->value);
    }

    public function isPublished(): bool
    {
        return $this->status === OfferStatus::Published;
    }

    public function isFeatured(): bool
    {
        return $this->featured_until !== null && $this->featured_until->isFuture();
    }

    /** Телефон рекрутера: +998XXXXXXXXX без пробелов и скобок; 9 цифр без кода страны дополняем 998 */
    protected function recruiterPhone(): Attribute
    {
        return Attribute::set(fn (?string $value) => self::normalizePhone($value));
    }

    /** Telegram рекрутера без @ и ссылки t.me/ */
    protected function recruiterTelegram(): Attribute
    {
        return Attribute::set(fn (?string $value) => self::normalizeTelegram($value));
    }

    protected function recruiterName(): Attribute
    {
        return Attribute::set(fn (?string $value) => filled($value) ? mb_substr(trim($value), 0, 150) : null);
    }

    public static function normalizePhone(?string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $value);
        if ($digits === '') {
            return null;
        }

        return '+'.(strlen($digits) === 9 ? '998'.$digits : $digits);
    }

    public static function normalizeTelegram(?string $value): ?string
    {
        $value = preg_replace('~^(https?://)?(www\.)?(t\.me|telegram\.me)/~i', '', trim((string) $value));
        $value = ltrim((string) $value, '@');

        return $value !== '' ? $value : null;
    }

    /**
     * Контакт рекрутера для этого посетителя. null — контакта нет вовсе.
     * Банку и модераторам — всегда; при public — всем; при applicants — тем, кто уже откликнулся.
     * Остальным при applicants — только имя и правило, чтобы страница объяснила, когда контакт откроется;
     * при hidden — ничего.
     */
    public function recruiterContactFor(?User $viewer, bool $ownerView = false): ?array
    {
        if (! $this->recruiter_phone && ! $this->recruiter_telegram) {
            return null;
        }

        $open = $ownerView
            || $this->contact_visibility === 'public'
            || ($viewer && $this->contact_visibility === 'applicants'
                && Application::where('offer_id', $this->id)->where('user_id', $viewer->id)->exists());

        // Скрытый контакт посетителям не показываем вовсе, даже имя
        if (! $open && $this->contact_visibility === 'hidden') {
            return null;
        }

        return [
            'name' => $this->recruiter_name,
            'phone' => $open ? $this->recruiter_phone : null,
            'telegram' => $open ? $this->recruiter_telegram : null,
            'visibility' => $this->contact_visibility,
            'is_open' => $open,
        ];
    }

    /** Подпись бейджа: обрезаем до размера колонки, пустая строка — как «нет подписи» */
    protected function promotionLabel(): Attribute
    {
        return Attribute::set(fn (?string $value) => filled($value) ? mb_substr(trim($value), 0, 40) : null);
    }

    /** Выгоды спецпредложения: не больше 6 пунктов по 40 символов — чтобы карточка не разъезжалась */
    protected function promotionPerks(): Attribute
    {
        return Attribute::set(fn ($value) => json_encode(
            collect(is_array($value) ? $value : (json_decode((string) $value, true) ?? []))
                ->map(fn ($perk) => mb_substr(trim((string) $perk), 0, 40))
                ->filter()
                ->take(6)
                ->values()
                ->all(),
            JSON_UNESCAPED_UNICODE,
        ));
    }

    /**
     * Спецпредложение для карточки и карусели: действует, пока вакансия «в топе» (featured_until).
     * Поля promotion_* задаёт только модератор в админке — работодатель через API их не меняет.
     *
     * @return array{kind: string, perks: list<string>, label: ?string}|null
     */
    public function promotion(): ?array
    {
        if ($this->promotion_kind === null || ! $this->isFeatured()) {
            return null;
        }

        return [
            'kind' => $this->promotion_kind,
            'perks' => array_values(array_filter((array) ($this->promotion_perks ?? []), fn ($perk) => filled($perk))),
            'label' => filled($this->promotion_label) ? $this->promotion_label : null,
        ];
    }
}
