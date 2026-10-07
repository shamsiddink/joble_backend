<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Bank */
class BankResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'full_name' => $this->full_name,
            // Файл знака лежит на фронте в public/banks; logo_url заполняется, если логотип загрузили в API
            'logo' => $this->logo,
            'logo_url' => $this->logo_file_id ? route('banks.logo', $this->slug) : null,
            'color' => $this->color,
            'compact' => $this->compact,
            'placeholder' => $this->placeholder,
            'keywords' => $this->keywords ?? [],
            'website' => $this->website,
            'offers_count' => $this->when(isset($this->offers_count), fn () => (int) $this->offers_count),
            // Полный профиль — только на странице банка
            $this->mergeWhen($request->routeIs('banks.show'), fn () => [
                'description' => $this->description,
                'license_number' => $this->license_number,
                'founded_year' => $this->founded_year,
                'employees_range' => $this->employees_range,
                'hq_city' => $this->city?->slug,
                'hq_city_name' => $this->city?->localizedName(),
                'socials' => (object) ($this->socials ?? []),
                'companies' => $this->whenLoaded('companies', fn () => $this->companies->map(fn ($company) => [
                    'slug' => $company->slug,
                    'name' => $company->name,
                    'is_verified' => $company->verified_at !== null,
                ])),
            ]),
        ];
    }
}
