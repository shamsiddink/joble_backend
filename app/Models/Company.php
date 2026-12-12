<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use App\Enums\CompanyStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Company extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'slug', 'name', 'legal_name', 'tin', 'website', 'description', 'size_range',
        // Профиль банка (онбординг рекрутера)
        'brand_color', 'tagline', 'founded_year', 'headquarters', 'branches_count',
        'phone', 'hr_email', 'telegram', 'instagram', 'benefits',
    ];

    protected function casts(): array
    {
        return [
            'status' => CompanyStatus::class,
            'verified_at' => 'datetime',
            'benefits' => 'array',
            'founded_year' => 'integer',
            'branches_count' => 'integer',
        ];
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'company_members')->withPivot('role', 'created_at');
    }

    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }

    public function interviews(): HasMany
    {
        return $this->hasMany(InterviewExperience::class);
    }

    public function bank(): BelongsTo
    {
        return $this->belongsTo(Bank::class);
    }

    public function logo(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'logo_file_id');
    }
}
