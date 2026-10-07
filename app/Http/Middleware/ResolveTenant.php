<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Определяет рабочее пространство: заголовок X-Tenant (slug или id), поддомен
 * acme.jobflow.uz, иначе единственный тенант пользователя. Доступ проверяется по членству.
 */
class ResolveTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user, 401);

        $key = $request->header('X-Tenant') ?: $this->fromSubdomain($request);

        $tenant = $key
            ? $user->tenants()
                ->where(fn ($query) => ctype_digit((string) $key)
                    ? $query->where('tenants.id', (int) $key)
                    : $query->where('tenants.slug', $key))
                ->first()
            : $user->tenants()->orderBy('tenants.id')->first();

        if ($key && ! $tenant) {
            abort(403, 'You are not a member of this workspace.');
        }

        app(TenantContext::class)->set($tenant);

        $response = $next($request);
        if ($tenant) {
            $response->headers->set('X-Tenant', $tenant->slug);
        }

        return $response;
    }

    /**
     * Поддомен считается именем пространства только на основном домене площадки
     * (JOBFLOW_TENANT_DOMAIN). Иначе 127.0.0.1 превратился бы в пространство «127».
     */
    private function fromSubdomain(Request $request): ?string
    {
        $domain = config('jobflow.tenant_domain');
        if (! $domain) {
            return null;
        }

        $host = $request->getHost();
        $suffix = '.'.ltrim($domain, '.');
        if (! str_ends_with($host, $suffix)) {
            return null;
        }

        $subdomain = substr($host, 0, -strlen($suffix));

        return $subdomain === '' || str_contains($subdomain, '.') || in_array($subdomain, ['www', 'api'], true)
            ? null
            : $subdomain;
    }
}
