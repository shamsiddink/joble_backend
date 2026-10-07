<?php

namespace App\Models;

use App\Enums\ExperienceLevel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CandidateProfile extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = [
        'headline', 'experience_level', 'city_id', 'desired_salary', 'desired_currency',
        'open_to_remote', 'about', 'links', 'cv_file_id',
    ];

    protected function casts(): array
    {
        return [
            'anonymous' => 'boolean',
            'hidden_banks' => 'array',
            'experience_level' => ExperienceLevel::class,
            'desired_salary' => 'decimal:2',
            'open_to_remote' => 'boolean',
            'links' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function cv(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'cv_file_id');
    }
}
