<?php

namespace App\Http\Requests;

use App\Enums\EducationDegree;
use App\Enums\ExperienceLevel;
use App\Enums\LanguageLevel;
use App\Enums\ResumeVisibility;
use App\Enums\WorkMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Создание (POST) и частичное изменение (PUT) резюме. */
class ResumeRequest extends FormRequest
{
    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'title' => [$required, 'string', 'min:3', 'max:150'],
            'category' => ['sometimes', 'nullable', 'string', 'exists:categories,slug'],
            'experience_level' => ['sometimes', 'nullable', Rule::enum(ExperienceLevel::class)],
            'city' => ['sometimes', 'nullable', 'string', 'exists:cities,slug'],
            'relocation' => ['sometimes', 'boolean'],
            'travel_ready' => ['sometimes', 'in:never,sometimes,often'],
            'employment_types' => ['sometimes', 'array', 'max:4'],
            'employment_types.*' => ['string', 'distinct', 'exists:employment_types,code'],
            'work_modes' => ['sometimes', 'array', 'max:3'],
            'work_modes.*' => [Rule::enum(WorkMode::class), 'distinct'],
            'salary_expectation' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'salary_currency' => ['sometimes', 'nullable', 'string', 'exists:currencies,code'],
            'about' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'contacts' => ['sometimes', 'array'],
            'contacts.*' => ['nullable', 'string', 'max:255'],
            'visibility' => ['sometimes', Rule::enum(ResumeVisibility::class)],

            'experiences' => ['sometimes', 'array', 'max:20'],
            'experiences.*.company' => ['required', 'string', 'max:150'],
            'experiences.*.position' => ['required', 'string', 'max:150'],
            'experiences.*.city' => ['nullable', 'string', 'max:80'],
            'experiences.*.website' => ['nullable', 'url', 'max:255'],
            'experiences.*.started_on' => ['required', 'date', 'before_or_equal:today'],
            'experiences.*.finished_on' => ['nullable', 'date', 'after_or_equal:experiences.*.started_on'],
            'experiences.*.description' => ['nullable', 'string', 'max:3000'],

            'educations' => ['sometimes', 'array', 'max:20'],
            'educations.*.kind' => ['nullable', 'in:education,course,certificate'],
            'educations.*.institution' => ['required', 'string', 'max:150'],
            'educations.*.faculty' => ['nullable', 'string', 'max:150'],
            'educations.*.degree' => ['nullable', Rule::enum(EducationDegree::class)],
            'educations.*.finished_year' => ['nullable', 'integer', 'min:1950', 'max:'.(date('Y') + 10)],

            'languages' => ['sometimes', 'array', 'max:10'],
            'languages.*.code' => ['required', 'string', 'min:2', 'max:5', 'distinct'],
            'languages.*.level' => ['required', Rule::enum(LanguageLevel::class)],

            'skills' => ['sometimes', 'array', 'max:30'],
            'skills.*.slug' => ['required', 'string', 'distinct', 'exists:skills,slug'],
            'skills.*.level' => ['nullable', 'integer', 'between:1,5'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('salary_currency')) {
            $this->merge(['salary_currency' => strtoupper((string) $this->input('salary_currency'))]);
        }
    }
}
