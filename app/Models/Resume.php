<?php

namespace App\Models;

use App\Enums\ExperienceLevel;
use App\Enums\ResumeStatus;
use App\Enums\ResumeVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Резюме-конструктор: у кандидата их может быть несколько под разные позиции. */
class Resume extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = [
        'title', 'category_id', 'experience_level', 'city_id', 'relocation', 'travel_ready',
        'employment_types', 'work_modes', 'salary_expectation', 'salary_currency', 'about', 'contacts',
        'visibility',
    ];

    protected $hidden = ['search_vector'];

    protected function casts(): array
    {
        return [
            'experience_level' => ExperienceLevel::class,
            'status' => ResumeStatus::class,
            'visibility' => ResumeVisibility::class,
            'relocation' => 'boolean',
            'employment_types' => 'array',
            'work_modes' => 'array',
            'contacts' => 'array',
            'salary_expectation' => 'decimal:2',
            'published_at' => 'datetime',
        ];
    }

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function photo(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'photo_file_id');
    }

    public function cv(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'cv_file_id');
    }

    public function experiences(): HasMany
    {
        return $this->hasMany(ResumeExperience::class)->orderBy('sort')->orderByDesc('started_on');
    }

    public function educations(): HasMany
    {
        return $this->hasMany(ResumeEducation::class)->orderBy('sort');
    }

    public function languages(): HasMany
    {
        return $this->hasMany(ResumeLanguage::class);
    }

    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'resume_skills')->withPivot('level');
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('resumes.status', ResumeStatus::Published->value);
    }

    /** Суммарный стаж в месяцах — считается по блокам опыта. */
    public function experienceMonths(): int
    {
        return (int) $this->experiences->sum(function (ResumeExperience $experience) {
            $end = $experience->finished_on ?? now();

            return max(0, $experience->started_on->diffInMonths($end));
        });
    }
}
