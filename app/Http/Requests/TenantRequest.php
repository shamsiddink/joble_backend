<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TenantRequest extends FormRequest
{
    public function rules(): array
    {
        $tenant = $this->route('tenant');
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:150'],
            'slug' => ['sometimes', 'string', 'max:63', 'alpha_dash', Rule::unique('tenants', 'slug')->ignore($tenant?->id)],
            'settings' => ['sometimes', 'array'],
            'settings.*' => ['nullable', 'string', 'max:255'],
        ];
    }
}
