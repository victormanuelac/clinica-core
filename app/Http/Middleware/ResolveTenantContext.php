<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenantContext
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function handle(Request $request, Closure $next, string $mode = 'optional'): Response
    {
        $host = Str::lower($request->getHost());
        /** @var array<int, string> $centralDomains */
        $centralDomains = array_map(
            static fn (string $domain): string => Str::lower($domain),
            (array) config('tenancy.central_domains', ['localhost', '127.0.0.1']),
        );

        if (in_array($host, $centralDomains, true)) {
            $this->tenantContext->clear();

            if ($mode === 'required') {
                abort(404);
            }

            return $next($request);
        }

        if ($mode === 'central') {
            $this->tenantContext->clear();
            abort(404);
        }

        $subdomain = $this->extractSubdomain($host);

        if ($subdomain === null) {
            $this->tenantContext->clear();
            abort(404);
        }

        $tenant = Tenant::query()
            ->where('subdomain', $subdomain)
            ->first();

        if (! $tenant instanceof Tenant) {
            $this->tenantContext->clear();
            abort(404);
        }

        if ($tenant->status === TenantStatus::Suspended) {
            $this->tenantContext->clear();

            return response()
                ->view('errors.tenant-suspended', [], 423)
                ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        }

        if (! $tenant->is_active || ! $tenant->status->allowsAccess()) {
            $this->tenantContext->clear();
            abort(404);
        }

        $this->tenantContext->set($tenant);
        $this->allowTenantPasskeyOrigin($request);

        $user = $request->user();

        if ($user instanceof User) {
            if (! $user->belongsToTenant($tenant)) {
                abort(403);
            }

            $user->unsetRelation('roles')->unsetRelation('permissions');
        }

        return $next($request);
    }

    private function extractSubdomain(string $host): ?string
    {
        $baseDomain = Str::lower((string) config('tenancy.base_domain', 'localhost'));
        $suffix = '.'.$baseDomain;

        if (! str_ends_with($host, $suffix)) {
            return null;
        }

        $candidate = Str::beforeLast($host, $suffix);

        if ($candidate === '' || str_contains($candidate, '.')) {
            return null;
        }

        return $candidate;
    }

    private function allowTenantPasskeyOrigin(Request $request): void
    {
        $origin = $request->getSchemeAndHttpHost();

        /** @var array<int, string> $fortifyOrigins */
        $fortifyOrigins = array_values(array_filter(
            (array) config('fortify.passkeys.allowed_origins', [config('app.url')]),
            static fn (mixed $item): bool => is_string($item) && $item !== '',
        ));

        if (! in_array($origin, $fortifyOrigins, true)) {
            $fortifyOrigins[] = $origin;
        }

        /** @var array<int, string> $passkeyOrigins */
        $passkeyOrigins = array_values(array_filter(
            (array) config('passkeys.allowed_origins', $fortifyOrigins),
            static fn (mixed $item): bool => is_string($item) && $item !== '',
        ));

        if (! in_array($origin, $passkeyOrigins, true)) {
            $passkeyOrigins[] = $origin;
        }

        config([
            'fortify.passkeys.allowed_origins' => $fortifyOrigins,
            'passkeys.allowed_origins' => $passkeyOrigins,
        ]);
    }
}
