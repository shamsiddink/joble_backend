<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Полное сохранение CV (PUT заменяет все разделы). Формат — как в docs/cv-api.md */
class CvRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $month = ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'];
        $url = ['nullable', 'string', 'max:255'];

        return [
            'title' => ['sometimes', 'string', 'max:120'],
            'template' => ['sometimes', 'in:classic,modern,compact'],
            'personal' => ['sometimes', 'array'],
            'personal.full_name' => ['nullable', 'string', 'max:150'],
            'personal.headline' => ['nullable', 'string', 'max:150'],
            'personal.email' => ['nullable', 'email', 'max:190'],
            'personal.phone' => ['nullable', 'string', 'max:40'],
            'personal.city' => ['nullable', 'string', 'max:120'],
            'personal.linkedin' => $url,
            'personal.github' => $url,
            'personal.portfolio' => $url,
            'summary' => ['nullable', 'string', 'max:2000'],

            'experiences' => ['sometimes', 'array', 'max:30'],
            'experiences.*.company' => ['nullable', 'string', 'max:190'],
            'experiences.*.position' => ['nullable', 'string', 'max:190'],
            'experiences.*.city' => ['nullable', 'string', 'max:120'],
            'experiences.*.start' => $month,
            'experiences.*.end' => $month,
            'experiences.*.current' => ['boolean'],
            'experiences.*.description' => ['nullable', 'string', 'max:4000'],

            'education' => ['sometimes', 'array', 'max:15'],
            'education.*.institution' => ['nullable', 'string', 'max:190'],
            'education.*.degree' => ['nullable', 'string', 'max:120'],
            'education.*.field' => ['nullable', 'string', 'max:190'],
            'education.*.start' => $month,
            'education.*.end' => $month,

            'skills' => ['sometimes', 'array', 'max:60'],
            'skills.*.name' => ['required', 'string', 'max:80'],

            'languages' => ['sometimes', 'array', 'max:15'],
            'languages.*.name' => ['required', 'string', 'max:60'],
            'languages.*.level' => ['required', 'in:A1,A2,B1,B2,C1,C2,native'],

            'certifications' => ['sometimes', 'array', 'max:30'],
            'certifications.*.name' => ['nullable', 'string', 'max:190'],
            'certifications.*.issuer' => ['nullable', 'string', 'max:190'],
            'certifications.*.date' => $month,
            'certifications.*.url' => $url,

            'projects' => ['sometimes', 'array', 'max:30'],
            'projects.*.name' => ['nullable', 'string', 'max:190'],
            'projects.*.role' => ['nullable', 'string', 'max:120'],
            'projects.*.url' => $url,
            'projects.*.description' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
