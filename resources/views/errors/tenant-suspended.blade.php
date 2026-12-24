<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', ['title' => 'Acceso suspendido temporalmente'])
    </head>
    <body class="flex min-h-screen items-center justify-center bg-stark-bg p-6 text-stark-text antialiased">
        <main class="w-full max-w-lg rounded-[6px] border-[2.5px] border-stark-dark bg-stark-surface shadow-brutal-lg">
            <div class="border-b-[2.5px] border-stark-dark bg-stark-dark px-6 py-4 text-stark-surface">
                <p class="font-mono text-xs tabular-nums text-stark-warning">HTTP 423 · SERVICIO SUSPENDIDO</p>
                {{-- unslop-anything-ignore heavy-weight --}}
                <h1 class="mt-1 font-display text-xl font-black tracking-tight">Acceso suspendido temporalmente</h1>
            </div>

            <div class="space-y-4 p-6 text-sm">
                <p class="leading-relaxed text-stark-text">
                    El portal de esta clínica se encuentra temporalmente inhabilitado por administración de la plataforma.
                </p>

                <div class="rounded-sm border-2 border-stark-border bg-stark-surface2 p-4 text-xs text-stark-muted">
                    <p class="font-display font-bold text-stark-dark">Custodia clínica protegida (Res. 1995/1999)</p>
                    <p class="mt-1">
                        Toda la información clínica y administrativa permanece cifrada e intacta. Contacte al administrador de su IPS para restablecer el acceso.
                    </p>
                </div>
            </div>
        </main>
    </body>
</html>
