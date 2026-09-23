<?php

namespace App\Http\Requests;

use App\Enums\AlertFrequency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SavedSearchRequest extends FormRequest
{
    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'name' => ['nullable', 'string', 'max:100'],
            'filters' => [$required, 'array'],
            'frequency' => ['sometimes', Rule::enum(AlertFrequency::class)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /** filters проверяются теми же правилами, что и GET /offers. */
    public function after(): array
    {
        return [function ($validator) {
            if (! is_array($this->input('filters'))) {
                return;
            }
            $rules = collect((new OfferFilterRequest)->rules())->except(['page', 'per_page', 'sort'])->all();
            $inner = Validator::make($this->input('filters'), $rules);
            foreach ($inner->errors()->messages() as $key => $messages) {
                foreach ($messages as $message) {
                    $validator->errors()->add("filters.{$key}", $message);
                }
            }
        }];
    }

    public function payload(): array
    {
        $data = $this->validated();
        if (isset($data['filters'])) {
            $allowed = array_keys((new OfferFilterRequest)->rules());
            $data['filters'] = collect($data['filters'])->only($allowed)->except(['page', 'per_page', 'sort'])->all();
        }

        return $data;
    }
}
