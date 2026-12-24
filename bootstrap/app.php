<?php

declare(strict_types=1);

use App\Http\Middleware\AssignRequestCorrelationId;
use App\Http\Middleware\EnforceClinicalSessionIdleTimeout;
use App\Http\Middleware\EnsureLandlordTwoFactorConfirmed;
use App\Http\Middleware\EnsureLandlordUser;
use App\Http\Middleware\EnsureTenantFeatureEnabled;
use App\Http\Middleware\ResolveTenantContext;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [
            AssignRequestCorrelationId::class,
        ]);

        $middleware->api(prepend: [
            AssignRequestCorrelationId::class,
        ]);

        $middleware->web(append: [
            ResolveTenantContext::class,
            EnforceClinicalSessionIdleTimeout::class,
            SecurityHeaders::class,
        ]);

        $middleware->prependToPriorityList(
            SubstituteBindings::class,
            ResolveTenantContext::class,
        );

        $middleware->alias([
            'tenant' => ResolveTenantContext::class,
            'landlord' => EnsureLandlordUser::class,
            'landlord.mfa' => EnsureLandlordTwoFactorConfirmed::class,
            'feature' => EnsureTenantFeatureEnabled::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
