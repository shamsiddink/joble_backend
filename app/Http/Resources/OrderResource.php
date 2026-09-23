<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Order */
class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'company_id' => $this->company_id,
            'offer_id' => $this->offer?->public_id,
            'plan' => $this->plan->code,
            'amount_uzs' => $this->amount_uzs,
            'status' => $this->status,
            'provider' => $this->provider,
            'paid_at' => $this->paid_at,
            'created_at' => $this->created_at,
        ];
    }
}
