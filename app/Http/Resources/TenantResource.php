<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Tenant */
class TenantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'status' => $this->status,
            'settings' => (object) ($this->settings ?? []),
            'role' => $this->whenPivotLoaded('tenant_members', fn () => $this->pivot->role),
            'companies_count' => $this->when(isset($this->companies_count), fn () => (int) $this->companies_count),
            'offers_count' => $this->when(isset($this->offers_count), fn () => (int) $this->offers_count),
            'created_at' => $this->created_at,
        ];
    }
}
