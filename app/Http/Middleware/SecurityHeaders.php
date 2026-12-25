<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'DENY', false);
        $response->headers->set('X-Content-Type-Options', 'nosniff', false);
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin', false);
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()', false);
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none', false);

        if ($request->isSecure() || app()->isProduction()) {
            $response->headers->set(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains',
                false,
            );
        }

        if ($this->isSensitiveClinicalRoute($request)) {
            $response->headers->set(
                'Cache-Control',
                'no-store, no-cache, must-revalidate, max-age=0, private',
            );
            $response->headers->set('Pragma', 'no-cache');
        }

        return $response;
    }

    private function isSensitiveClinicalRoute(Request $request): bool
    {
        return $request->is(
            'dashboard',
            'hce',
            'hce/*',
            'pacientes',
            'pacientes/*',
            'agenda',
            'agenda/*',
            'especialistas',
            'especialistas/*',
            'medicos',
            'medicos/*',
            'usuarios',
            'usuarios/*',
            'consultorios',
            'consultorios/*',
            'contratos',
            'contratos/*',
            'catalogos',
            'catalogos/*',
            'rips',
            'rips/*',
            'auditoria',
            'auditoria/*',
            'soporte',
            'soporte/*',
            'integraciones/*',
            'landlord',
            'landlord/*',
            'settings/*',
            'livewire*',
        );
    }
}
