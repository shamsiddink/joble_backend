<?php

namespace App\Http\Resources;

use App\Models\Bank;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Company */
class CompanyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            // Свой логотип, если загружен; иначе фронт рисует знак банка из public/banks
            'logo_url' => $this->logo_file_id ? route('files.logo', $this->slug) : null,
            'bank' => $this->whenLoaded('bank', fn () => $this->bank ? [
                'slug' => $this->bank->slug,
                'name' => $this->bank->name,
                'full_name' => $this->bank->full_name,
                'logo' => $this->bank->logo,
                'color' => $this->bank->color,
            ] : null),
            'website' => $this->website,
            'description' => $this->description,
            'size_range' => $this->size_range,
            'is_verified' => $this->verified_at !== null,
            // Профиль банка: bank_key — slug банка из справочника (логотип и цвет на фронте, src/lib/banks.ts)
            'bank_key' => Bank::slugById($this->bank_id),
            'brand_color' => $this->brand_color,
            'tagline' => $this->tagline,
            'founded_year' => $this->founded_year,
            'headquarters' => $this->headquarters,
            'branches_count' => $this->branches_count,
            'phone' => $this->phone,
            'hr_email' => $this->hr_email,
            'telegram' => $this->telegram,
            'instagram' => $this->instagram,
            'benefits' => $this->benefits ?? [],
            'profile_completed' => $this->bank_id !== null && filled($this->tagline) && filled($this->description),
            'active_offers_count' => $this->when(isset($this->active_offers_count), fn () => (int) $this->active_offers_count),
            // Поля ниже видят только участники компании (кабинет работодателя)
            $this->mergeWhen($request->is('api/v1/employer/*', 'api/v1/admin/*'), fn () => [
                'legal_name' => $this->legal_name,
                'tin' => $this->tin,
                'status' => $this->status,
                'role' => $this->whenPivotLoaded('company_members', fn () => $this->pivot->role),
                'created_at' => $this->created_at,
            ]),
        ];
    }
}
