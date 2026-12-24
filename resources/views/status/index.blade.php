<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <title>Estado del servicio — Clinica Core</title>
        @vite(['resources/css/app.css'])
    </head>
    <body class="min-h-screen bg-stark-bg text-stark-text antialiased p-6">
        <main class="mx-auto flex w-full max-w-4xl flex-col gap-6">
            <header class="flex flex-wrap items-center justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
                <div>
                    <p class="font-mono text-xs font-bold text-stark-muted">CLINICA CORE · ESTADO PÚBLICO</p>
                    <h1 class="mt-1 font-display text-3xl font-bold text-stark-dark">{{ $status['overall_label'] }}</h1>
                </div>
                <span class="rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-1.5 font-mono text-xs font-bold text-stark-dark shadow-brutal-sm">
                    {{ strtoupper($status['overall']) }}
                </span>
            </header>

            <section class="grid gap-3 sm:grid-cols-2">
                @foreach ($status['components'] as $component)
                    <div class="flex items-center justify-between rounded-[8px] border-2 border-stark-dark bg-stark-surface p-4 shadow-brutal-sm">
                        <span class="font-display text-sm font-bold text-stark-dark">{{ $component['name'] }}</span>
                        <span class="rounded-xs border border-stark-dark px-2.5 py-0.5 font-mono text-xs font-bold {{ $component['status'] === 'operational' ? 'bg-stark-surface2 text-stark-dark' : ($component['status'] === 'outage' ? 'bg-stark-danger/15 text-stark-danger' : 'bg-stark-warning/20 text-stark-dark') }}">
                            {{ $component['label'] }}
                        </span>
                    </div>
                @endforeach
            </section>

            <section class="rounded-[8px] border-2 border-stark-dark bg-stark-surface p-5 shadow-brutal">
                <h2 class="font-display text-lg font-bold text-stark-dark">Incidentes y mantenimientos activos</h2>
                @forelse ($status['active_incidents'] as $incident)
                    <article class="mt-3 rounded-[6px] border-2 border-stark-dark bg-stark-surface2 p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="font-display text-base font-bold text-stark-dark">{{ $incident['title'] }}</h3>
                            <span class="rounded-xs border border-stark-dark bg-stark-surface px-2 py-0.5 font-mono text-xs font-bold text-stark-dark">
                                {{ $incident['status_label'] }}
                            </span>
                        </div>
                        <p class="mt-2 whitespace-pre-line text-sm text-stark-text">{{ $incident['public_message'] }}</p>
                    </article>
                @empty
                    <p class="mt-2 text-sm text-stark-muted">No hay incidentes ni mantenimientos activos en este momento.</p>
                @endforelse
            </section>

            @if ($status['recent_resolved'] !== [])
                <section class="rounded-[8px] border-2 border-stark-border bg-stark-surface p-5">
                    <h2 class="font-display text-base font-bold text-stark-dark">Historial reciente (últimos 14 días)</h2>
                    <ul class="mt-3 flex flex-col gap-2 text-sm">
                        @foreach ($status['recent_resolved'] as $item)
                            <li class="flex flex-wrap items-center justify-between gap-2 border-b border-stark-border pb-2 last:border-b-0 last:pb-0">
                                <span class="font-semibold text-stark-dark">{{ $item['title'] }}</span>
                                <span class="font-mono text-xs text-stark-muted">Resuelto</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <footer class="rounded-[6px] border-2 border-stark-dark bg-stark-surface2 p-4 text-xs text-stark-text">
                <p class="font-display font-bold text-stark-dark">Canal alterno de contingencia</p>
                <p class="mt-1 text-stark-muted">
                    Si no puedes ingresar a tu portal clínico, escribe a
                    <strong class="font-mono text-stark-dark">{{ $status['support_email'] }}</strong>
                    sin adjuntar cédulas ni historias clínicas de pacientes.
                </p>
            </footer>
        </main>
    </body>
</html>
