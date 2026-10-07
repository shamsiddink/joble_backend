<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\SubscriptionInvoice */
class SubscriptionInvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'number' => $this->number,
            'subscription_id' => $this->subscription->public_id,
            'plan' => $this->plan,
            'billing_period' => $this->billing_period,
            'issued_at' => $this->issued_at?->toIso8601ZuluString(),
            'period_start' => $this->period_start?->toIso8601ZuluString(),
            'period_end' => $this->period_end?->toIso8601ZuluString(),
            'amount' => $this->amount,
            'credit' => $this->credit,
            'total' => $this->total,
            'currency' => trim($this->currency),
            'status' => $this->status,
            'payment_method' => $this->payment_method ?? '',
        ];
    }
}
