<?php

namespace App\Http\Requests;

use App\Enums\ExperienceLevel;
use App\Enums\OfferSort;
use App\Enums\WorkMode;
use App\Enums\WorkType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Фильтры ленты. Массивы принимаются как work_mode[]=remote&work_mode[]=hybrid
 * или через запятую: work_mode=remote,hybrid.
 */
class OfferFilterRequest extends FormRequest
{
    private const LIST_FIELDS = ['work_mode', 'experience', 'work_type', 'employment_type', 'skills', 'bank'];

    protected function prepareForValidation(): void
    {
        $merge = [];
        foreach (self::LIST_FIELDS as $field) {
            $value = $this->query($field);
            if (is_string($value)) {
                $merge[$field] = array_values(array_filter(array_map('trim', explode(',', $value))));
            }
        }
        if ($this->has('currency')) {
            $merge['currency'] = strtoupper((string) $this->query('currency'));
        }
        // ?with_salary=true приходит строкой: правило boolean её не принимает
        if ($this->has('with_salary')) {
            $merge['with_salary'] = filter_var($this->query('with_salary'), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? $this->query('with_salary');
        }
        $this->merge($merge);
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'exists:categories,slug'],
            'bank' => ['nullable', 'array', 'max:10'],
            'bank.*' => ['string', 'exists:banks,slug'],
            'region' => ['nullable', 'string', 'exists:regions,code'],
            'city' => ['nullable', 'string', 'exists:cities,slug'],
            'company' => ['nullable', 'string', 'max:80'],
            'work_mode' => ['nullable', 'array'],
            'work_mode.*' => [Rule::enum(WorkMode::class)],
            'experience' => ['nullable', 'array'],
            'experience.*' => [Rule::enum(ExperienceLevel::class)],
            'work_type' => ['nullable', 'array'],
            'work_type.*' => [Rule::enum(WorkType::class)],
            'employment_type' => ['nullable', 'array'],
            'employment_type.*' => ['string', 'exists:employment_types,code'],
            'skills' => ['nullable', 'array', 'max:5'],
            'skills.*' => ['string', 'max:80'],
            'salary_min' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'exists:currencies,code'],
            'with_salary' => ['nullable', 'boolean'],
            'published_within' => ['nullable', 'integer', 'in:1,3,7,14,30'],
            'sort' => ['nullable', Rule::enum(OfferSort::class)],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.config('jobflow.per_page_max')],
        ];
    }

    /** Только фильтры, без пагинации. */
    public function filters(): array
    {
        return collect($this->validated())->except(['page', 'per_page'])->all();
    }
}
