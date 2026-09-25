<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Order extends Model
{
    use BelongsToTenant;

    protected $fillable = ['company_id', 'offer_id', 'pricing_plan_id', 'created_by', 'amount_uzs', 'status', 'provider'];

    protected function casts(): array
    {
        return ['status' => OrderStatus::class, 'paid_at' => 'datetime', 'amount_uzs' => 'integer'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PricingPlan::class, 'pricing_plan_id');
    }
}
