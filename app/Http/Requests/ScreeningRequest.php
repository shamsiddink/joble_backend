<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Вопросы отбора вакансии — контракт docs/screening-api.md. */
class ScreeningRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'questions' => ['present', 'array', 'max:12'],
            'questions.*.id' => ['required', 'string', 'max:40', 'distinct'],
            'questions.*.type' => ['required', 'in:yesno,choice,number,text'],
            'questions.*.text' => ['required', 'string', 'max:300'],
            'questions.*.weight' => ['required', 'integer', 'between:1,3'],
            'questions.*.options' => ['nullable', 'array', 'max:8'],
            'questions.*.options.*' => ['string', 'max:80'],
            'questions.*.rule' => ['nullable', 'array'],
            'questions.*.rule.expect' => ['nullable', 'in:yes,no'],
            'questions.*.rule.allowed' => ['nullable', 'array', 'max:8'],
            'questions.*.rule.allowed.*' => ['string', 'max:80'],
            'questions.*.rule.min' => ['nullable', 'numeric'],
            'questions.*.rule.max' => ['nullable', 'numeric'],
        ];
    }
}
