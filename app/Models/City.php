<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class City extends Model
{
    use HasLocalizedName;

    public $timestamps = false;

    protected $guarded = ['id', 'location'];

    // location — вычисляемая PostGIS-колонка, в модель её не тянем
    protected $hidden = ['location'];

    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float', 'is_popular' => 'boolean'];
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }
}
