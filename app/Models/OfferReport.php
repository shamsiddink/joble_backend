<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Жалоба на вакансию (см. миграцию create_offer_reports) */
class OfferReport extends Model
{
    public const OPEN = 'open';

    public const DISMISSED = 'dismissed';

    public const ACTIONED = 'actioned';

    public const REASONS = ['fake', 'asks_money', 'personal_data', 'spam', 'other'];

    protected $fillable = ['offer_id', 'user_id', 'reason', 'comment'];

    protected $attributes = ['status' => self::OPEN];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', self::OPEN);
    }
}
