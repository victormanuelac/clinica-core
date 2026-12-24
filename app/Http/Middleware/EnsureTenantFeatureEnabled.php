<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Tenancy\TenantFeatureService;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantFeatureEnabled
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly TenantFeatureService $featureService,
    ) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $tenant = $this->tenantContext->get();

        if ($tenant !== null && ! $this->featureService->hasFeature($tenant, $feature)) {
            abort(403, 'Este módulo no está incluido en el plan SaaS contratado por tu clínica.');
        }

        return $next($request);
    }
}
