<?php

namespace App\Http\Requests;

use App\Enums\ExperienceLevel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->filled('desired_currency')) {
            $this->merge(['desired_currency' => strtoupper((string) $this->input('desired_currency'))]);
        }
    }

    public function rules(): array
    {
        return [
            'full_name' => ['sometimes', 'string', 'max:150'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'locale' => ['sometimes', 'in:uz,ru,en'],
            'headline' => ['sometimes', 'nullable', 'string', 'max:150'],
            'experience_level' => ['sometimes', 'nullable', Rule::enum(ExperienceLevel::class)],
            'city' => ['sometimes', 'nullable', 'string', 'exists:cities,slug'],
            'desired_salary' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'desired_currency' => ['sometimes', 'nullable', 'string', 'exists:currencies,code'],
            'open_to_remote' => ['sometimes', 'boolean'],
            'about' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'links' => ['sometimes', 'array'],
            'links.*' => ['nullable', 'string', 'max:255'],
            'skills' => ['sometimes', 'array', 'max:30'],
            'skills.*.slug' => ['required', 'string', 'distinct', 'exists:skills,slug'],
            'skills.*.level' => ['nullable', 'integer', 'between:1,5'],
        ];
    }
}
