<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\CompanyResource;
use Illuminate\Http\Request;

/** Компания в админке сайта: профиль банка + размер команды и число вакансий */
class AdminCompanyResource extends CompanyResource
{
    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'members_count' => (int) ($this->members_count ?? 0),
            'offers_count' => (int) ($this->offers_count ?? 0),
            'active_offers_count' => (int) ($this->active_offers_count ?? 0),
        ]);
    }
}
