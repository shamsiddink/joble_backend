<?php

namespace App\Models;

use App\Enums\AlertFrequency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavedSearch extends Model
{
    protected $fillable = ['name', 'filters', 'frequency', 'is_active'];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'frequency' => AlertFrequency::class,
            'is_active' => 'boolean',
            'last_sent_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
