<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cv extends Model
{
    use HasUuids;

    protected $fillable = [
        'title', 'is_default', 'template', 'full_name', 'headline', 'email', 'phone', 'city',
        'linkedin', 'github', 'portfolio', 'summary',
    ];

    protected $casts = ['is_default' => 'boolean'];

    public const SECTIONS = ['experiences', 'educations', 'skills', 'languages', 'certifications', 'projects'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function experiences(): HasMany
    {
        return $this->hasMany(CvExperience::class)->orderBy('position');
    }

    public function educations(): HasMany
    {
        return $this->hasMany(CvEducation::class)->orderBy('position');
    }

    public function skills(): HasMany
    {
        return $this->hasMany(CvSkill::class)->orderBy('position');
    }

    public function languages(): HasMany
    {
        return $this->hasMany(CvLanguage::class)->orderBy('position');
    }

    public function certifications(): HasMany
    {
        return $this->hasMany(CvCertification::class)->orderBy('position');
    }

    public function projects(): HasMany
    {
        return $this->hasMany(CvProject::class)->orderBy('position');
    }
}
