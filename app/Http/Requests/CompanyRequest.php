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

            // Профиль банка (онбординг). bank_key — slug банка из справочника, хранится как bank_id
            'bank_key' => ['sometimes', 'nullable', 'string', 'max:30', Rule::exists('banks', 'slug')],
            'brand_color' => ['sometimes', 'nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'tagline' => ['sometimes', 'nullable', 'string', 'max:160'],
            'founded_year' => ['sometimes', 'nullable', 'integer', 'min:1900', 'max:'.now()->year],
            'headquarters' => ['sometimes', 'nullable', 'string', 'max:255'],
            'branches_count' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ()-]{7,20}$/'],
            'hr_email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'telegram' => ['sometimes', 'nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_]{4,32}$/'],
            'instagram' => ['sometimes', 'nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_.]{1,30}$/'],
            'benefits' => ['sometimes', 'array', 'max:8'],
            'benefits.*' => ['string', 'max:60'],
        ];
    }

    /** Ники соцсетей храним без «@», пустые строки — как null, пустые пункты «почему у нас» убираем */
    protected function prepareForValidation(): void
    {
        $clean = [];
        foreach (['telegram', 'instagram'] as $field) {
            if ($this->has($field)) {
                $value = trim((string) $this->input($field));
                $clean[$field] = $value === '' ? null : ltrim($value, '@');
            }
        }
        if ($this->has('benefits') && is_array($this->input('benefits'))) {
            $clean['benefits'] = array_values(array_filter(array_map(fn ($b) => trim((string) $b), $this->input('benefits'))));
        }
        $this->merge($clean);
    }
}
