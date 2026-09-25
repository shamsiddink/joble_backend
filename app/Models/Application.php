<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Application extends Model
{
    protected $fillable = [
        'offer_id', 'user_id', 'full_name', 'email', 'phone', 'cv_file_id', 'resume_id', 'cover_letter',
        'expected_salary', 'expected_currency', 'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'expected_salary' => 'decimal:2',
        ];
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cv(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'cv_file_id');
    }

    public function resume(): BelongsTo
    {
        return $this->belongsTo(Resume::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ApplicationEvent::class)->orderBy('created_at')->orderBy('id');
    }
}
