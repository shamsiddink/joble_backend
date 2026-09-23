<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedName;
use Illuminate\Database\Eloquent\Model;

class PricingPlan extends Model
{
    use HasLocalizedName;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['features' => 'array', 'is_active' => 'boolean', 'price_uzs' => 'integer'];
    }
}
