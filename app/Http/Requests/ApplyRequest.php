<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Отклик. Гость заполняет имя и email сам, авторизованному они подставляются из аккаунта. */
class ApplyRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // В multipart всё приходит строками: "1", "true", "on" должны стать булевым
        if ($this->has('anonymous')) {
            $this->merge(['anonymous' => filter_var($this->input('anonymous'), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? $this->input('anonymous')]);
        }

        if ($this->filled('expected_currency')) {
            $this->merge(['expected_currency' => strtoupper((string) $this->input('expected_currency'))]);
        }
    }

    public function rules(): array
    {
        $guest = $this->user('sanctum') === null;
        // Файл не нужен, если выбрано резюме или оно уже есть в профиле
        // Файл не нужен, если выбрано резюме, CV GoStaff или оно уже есть в профиле
        $cvRequired = ! $this->filled('resume_id') && ! $this->filled('gostaff_cv_id')
            && ($guest || $this->user('sanctum')?->candidateProfile?->cv_file_id === null);

        return [
            'full_name' => [$guest ? 'required' : 'nullable', 'string', 'max:150'],
            'email' => [$guest ? 'required' : 'nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'cover_letter' => ['nullable', 'string', 'max:5000'],
            'expected_salary' => ['nullable', 'numeric', 'min:0'],
            'expected_currency' => ['nullable', 'string', 'exists:currencies,code'],
            'resume_id' => ['nullable', 'uuid', 'exists:resumes,public_id'],
            'gostaff_cv_id' => ['nullable', 'uuid'],
            // Анонимный отклик: имя и контакты работодатель увидит после согласия кандидата
            'anonymous' => ['nullable', 'boolean'],
            // Ответы на вопросы отбора приходят JSON-строкой в multipart
            'screening_answers' => ['nullable', 'json'],
            'cv' => [$cvRequired ? 'required' : 'nullable', 'file',
                'mimes:'.implode(',', config('jobflow.cv_mimes')), 'max:'.config('jobflow.cv_max_kb')],
        ];
    }
}
