<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** История собеседования в компании: публикуется после модерации. */
class InterviewExperience extends Model
{
    protected $fillable = ['role', 'stages', 'questions', 'difficulty', 'result', 'happened_at'];

    protected function casts(): array
    {
        return ['stages' => 'array', 'happened_at' => 'datetime'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
