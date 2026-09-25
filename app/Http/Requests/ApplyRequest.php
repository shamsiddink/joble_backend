<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Отклик. Гость заполняет имя и email сам, авторизованному они подставляются из аккаунта. */
class ApplyRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->filled('expected_currency')) {
            $this->merge(['expected_currency' => strtoupper((string) $this->input('expected_currency'))]);
        }
    }

    public function rules(): array
    {
        $guest = $this->user('sanctum') === null;
        // Файл не нужен, если выбрано резюме или оно уже есть в профиле
        $cvRequired = ! $this->filled('resume_id') && ! $this->hasAny(['resume_id'])
            && ($guest || $this->user('sanctum')?->candidateProfile?->cv_file_id === null);

        return [
            'full_name' => [$guest ? 'required' : 'nullable', 'string', 'max:150'],
            'email' => [$guest ? 'required' : 'nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'cover_letter' => ['nullable', 'string', 'max:5000'],
            'expected_salary' => ['nullable', 'numeric', 'min:0'],
            'expected_currency' => ['nullable', 'string', 'exists:currencies,code'],
            'resume_id' => ['nullable', 'uuid', 'exists:resumes,public_id'],
            'cv' => [$cvRequired ? 'required' : 'nullable', 'file',
                'mimes:'.implode(',', config('jobflow.cv_mimes')), 'max:'.config('jobflow.cv_max_kb')],
        ];
    }
}
