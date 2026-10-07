<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SubscriptionCheckoutRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'plan' => ['required', 'string', 'in:'.implode(',', array_keys(config('billing.plans')))],
            'billing_period' => ['required', 'in:monthly,annual'],
            'payment_method' => ['required', 'string', 'max:20'],
        ];
    }
}
