<?php

namespace App\Http\Requests;

use App\Enums\ApplyMethod;
use App\Enums\ExperienceLevel;
use App\Enums\LanguageLevel;
use App\Enums\SalaryPeriod;
use App\Enums\WorkMode;
use App\Enums\WorkType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Создание (POST) и частичное изменение (PUT/PATCH) вакансии. */
class OfferRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_array($this->input('salaries'))) {
            $this->merge(['salaries' => array_map(function ($row) {
                if (is_array($row) && isset($row['currency']) && is_string($row['currency'])) {
                    $row['currency'] = strtoupper($row['currency']);
                }

                return $row;
            }, $this->input('salaries'))]);
        }
    }

    public function rules(): array
    {
        $creating = $this->isMethod('post');
        $req = $creating ? 'required' : 'sometimes';
        $method = $this->input('apply_method', $this->route('offer')?->apply_method?->value ?? 'internal');

        return [
            'company_id' => [$creating ? 'required' : 'prohibited', 'integer', 'exists:companies,id'],
            'title' => [$req, 'string', 'min:3', 'max:200'],
            'description' => [$req, 'string', 'min:20', 'max:20000'],
            'category' => [$req, 'string', 'exists:categories,slug'],
            'experience_level' => [$req, Rule::enum(ExperienceLevel::class)],
            'work_mode' => [$req, Rule::enum(WorkMode::class)],
            'work_type' => ['sometimes', Rule::enum(WorkType::class)],
            'apply_method' => ['sometimes', Rule::enum(ApplyMethod::class)],
            'apply_url' => [Rule::requiredIf($method === 'external'), 'nullable', 'url', 'max:500'],
            'apply_email' => [Rule::requiredIf($method === 'email'), 'nullable', 'email', 'max:255'],

            'salaries' => [$req, 'array', 'min:1', 'max:4'],
            'salaries.*.employment_type' => ['required', 'string', 'distinct', 'exists:employment_types,code'],
            'salaries.*.currency' => ['nullable', 'string', 'exists:currencies,code'],
            'salaries.*.amount_min' => ['nullable', 'numeric', 'min:0'],
            'salaries.*.amount_max' => ['nullable', 'numeric', 'min:0'],
            'salaries.*.period' => ['nullable', Rule::enum(SalaryPeriod::class)],
            'salaries.*.is_gross' => ['nullable', 'boolean'],

            // Для remote локации можно не указывать; первая локация — основная
            'locations' => [Rule::requiredIf($creating && $this->input('work_mode') !== 'remote'), 'array', 'max:10'],
            'locations.*.city' => ['required', 'string', 'exists:cities,slug'],
            'locations.*.address' => ['nullable', 'string', 'max:255'],
            'locations.*.lat' => ['nullable', 'numeric', 'between:37,46', 'required_with:locations.*.lng'],
            'locations.*.lng' => ['nullable', 'numeric', 'between:55,74', 'required_with:locations.*.lat'],

            // Подробности вакансии
            'responsibilities' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'requirements' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'nice_to_have' => ['sometimes', 'nullable', 'string', 'max:3000'],
            'benefits' => ['sometimes', 'array', 'max:20'],
            'benefits.*' => ['string', 'max:60'],
            'languages' => ['sometimes', 'array', 'max:5'],
            'languages.*.code' => ['required', 'string', 'min:2', 'max:5', 'distinct'],
            'languages.*.level' => ['required', Rule::enum(LanguageLevel::class)],
            'interview_steps' => ['sometimes', 'array', 'max:8'],
            'interview_steps.*' => ['string', 'max:120'],
            'work_schedule' => ['sometimes', 'nullable', 'in:5/2,2/2,6/1,flexible,shift'],
            'hours_per_week' => ['sometimes', 'nullable', 'integer', 'between:1,80'],
            'probation_months' => ['sometimes', 'nullable', 'integer', 'between:0,12'],
            'vacancies_count' => ['sometimes', 'integer', 'between:1,999'],
            'team_size' => ['sometimes', 'nullable', 'integer', 'between:1,10000'],
            'education_level' => ['sometimes', 'nullable', 'in:none,secondary,vocational,bachelor,master,phd'],
            'travel_required' => ['sometimes', 'nullable', 'in:never,sometimes,often'],
            'accepts_students' => ['sometimes', 'boolean'],
            'accepts_disabled' => ['sometimes', 'boolean'],

            'skills' => ['sometimes', 'array', 'max:15'],
            'skills.*.slug' => ['required', 'string', 'distinct', 'exists:skills,slug'],
            'skills.*.level' => ['nullable', 'integer', 'between:1,5'],
            'skills.*.is_required' => ['nullable', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            foreach ((array) $this->input('salaries', []) as $i => $row) {
                $min = $row['amount_min'] ?? null;
                $max = $row['amount_max'] ?? null;
                if (is_numeric($min) && is_numeric($max) && $min > $max) {
                    $validator->errors()->add("salaries.{$i}.amount_max", 'amount_max must be greater than or equal to amount_min.');
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'locations.*.lat.between' => 'The point must be inside Uzbekistan.',
            'locations.*.lng.between' => 'The point must be inside Uzbekistan.',
        ];
    }
}
