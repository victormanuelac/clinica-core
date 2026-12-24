@php
    $requestId = (string) (request()->attributes->get('request_id') ?? request()->header('X-Request-Id') ?? '');
    $routeName = (string) (request()->route()?->getName() ?? '');
    $canReport = auth()->check() && app(\App\Support\Tenancy\TenantContext::class)->check();
@endphp
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <title>Acceso restringido · Clinica Core</title>
        @vite(['resources/css/app.css'])
    </head>
    <body class="min-h-screen bg-stark-bg text-stark-text antialiased flex items-center justify-center p-6">
        <main class="w-full max-w-lg rounded-[8px] border-[2.5px] border-stark-dark bg-stark-surface p-6 shadow-brutal-lg">
            <span class="inline-flex items-center rounded-xs border-2 border-stark-dark bg-stark-warning/20 px-2.5 py-0.5 font-mono text-xs font-bold text-stark-dark">
                HTTP 403 · Acceso denegado
            </span>
            <h1 class="mt-3 font-display text-2xl font-bold text-stark-dark">
                No tienes permisos para acceder a este recurso
            </h1>
            <p class="mt-2 text-sm text-stark-muted">
                Si consideras que tu rol o plan contratado debería permitir esta acción, consulta con el administrador de tu clínica o reporta el código técnico.
            </p>
            @if ($requestId !== '')
                <div class="mt-4 rounded-[6px] border-2 border-stark-dark bg-stark-surface2 p-3 text-xs">
                    <p class="font-semibold text-stark-dark">Código de referencia técnico</p>
                    <p class="mt-1 font-mono text-sm font-bold text-stark-text">{{ $requestId }}</p>
                </div>
            @endif
            <div class="mt-6 flex flex-wrap items-center gap-3">
                <a href="{{ url('/dashboard') }}" class="inline-flex items-center rounded-[6px] border-2 border-stark-dark bg-stark-surface px-4 py-2 text-sm font-semibold text-stark-dark shadow-brutal-sm">
                    Ir al inicio
                </a>
                @if ($canReport)
                    <a href="{{ route('support.index', ['report' => 1, 'request_id' => $requestId, 'from_route' => $routeName]) }}" class="inline-flex items-center rounded-[6px] border-2 border-stark-dark bg-stark-dark px-4 py-2 text-sm font-semibold text-stark-surface shadow-brutal-sm">
                        Reportar este problema
                    </a>
                @endif
            </div>
        </main>
    </body>
</html>
