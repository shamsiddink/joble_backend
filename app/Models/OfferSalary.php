<?php

namespace App\Models;

use App\Enums\SalaryPeriod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfferSalary extends Model
{
    public $timestamps = false;

    protected $fillable = ['employment_type_id', 'currency_code', 'amount_min', 'amount_max', 'period', 'is_gross'];

    protected function casts(): array
    {
        return [
            'amount_min' => 'float',
            'amount_max' => 'float',
            'period' => SalaryPeriod::class,
            'is_gross' => 'boolean',
        ];
    }

    public function employmentType(): BelongsTo
    {
        return $this->belongsTo(EmploymentType::class);
    }
}
