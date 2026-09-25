<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;

/**
 * Текущее рабочее пространство запроса. Пока оно задано, модели с трейтом
 * BelongsToTenant автоматически фильтруются по нему.
 */
class TenantContext
{
    private ?Tenant $tenant = null;

    public function set(?Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function get(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?int
    {
        return $this->tenant?->id;
    }

    public function has(): bool
    {
        return $this->tenant !== null;
    }
}
