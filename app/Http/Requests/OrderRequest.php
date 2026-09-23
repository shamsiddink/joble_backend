<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OrderRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'plan' => ['required', 'string', Rule::exists('pricing_plans', 'code')->where('is_active', true)],
            'offer_id' => ['nullable', 'uuid', 'exists:offers,public_id'],
            'provider' => ['nullable', 'in:payme,click,uzum,invoice'],
        ];
    }
}
