<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Формат из docs/billing-api.md: даты ISO-8601, идентификаторы строковые.
 *
 * @mixin \App\Models\Subscription
 */
class SubscriptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'plan' => $this->plan,
            'billing_period' => $this->billing_period,
            'price' => $this->price,
            'currency' => trim($this->currency),
            'status' => $this->status,
            'started_at' => $this->started_at?->toIso8601ZuluString(),
            'current_period_start' => $this->current_period_start?->toIso8601ZuluString(),
            'current_period_end' => $this->current_period_end?->toIso8601ZuluString(),
            'next_billing_date' => $this->next_billing_date?->toIso8601ZuluString(),
            'auto_renew' => $this->auto_renew,
            'cancelled_at' => $this->cancelled_at?->toIso8601ZuluString(),
            'payment_method' => $this->payment_method ?? '',
            'scheduled_change' => $this->scheduled_change,
        ];
    }
}
