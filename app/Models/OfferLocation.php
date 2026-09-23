<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfferLocation extends Model
{
    public $timestamps = false;

    protected $fillable = ['city_id', 'address', 'lat', 'lng', 'is_primary'];

    protected $hidden = ['location'];

    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float', 'is_primary' => 'boolean'];
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }
}
