<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompanyRequest extends FormRequest
{
    public function rules(): array
    {
        $company = $this->route('company');
        $required = $company ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'string', 'max:150'],
            'slug' => ['sometimes', 'string', 'max:80', 'alpha_dash', Rule::unique('companies', 'slug')->ignore($company?->id)],
            'legal_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tin' => ['sometimes', 'nullable', 'digits:9', Rule::unique('companies', 'tin')->ignore($company?->id)],
            'website' => ['sometimes', 'nullable', 'url', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'size_range' => ['sometimes', 'nullable', 'in:1-10,11-50,51-200,201-1000,1000+'],
        ];
    }
}
