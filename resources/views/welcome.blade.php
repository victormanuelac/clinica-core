<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-stark-bg text-stark-text antialiased">
        <div class="mx-auto flex min-h-screen max-w-5xl flex-col px-6 py-8">
            <header class="flex items-center justify-between gap-4 border-b-[2.5px] border-stark-dark pb-5">
                <a href="{{ route('home') }}" class="flex items-center gap-3 font-display text-lg font-bold text-stark-dark focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark rounded-[6px]">
                    <span class="flex size-10 items-center justify-center rounded-[6px] border-[2.5px] border-stark-dark bg-stark-brand text-stark-surface shadow-brutal-sm">
                        <x-app-logo-icon class="size-5 text-stark-surface" />
                    </span>
                    <span>{{ config('app.name', 'App Clínica') }}</span>
                </a>

                @if (Route::has('login'))
                    <nav class="flex items-center gap-3">
                        @auth
                            <x-stark-button variant="brand" :href="route('dashboard')">
                                {{ __('Dashboard') }}
                            </x-stark-button>
                        @else
                            <x-stark-button variant="brand" :href="route('login')">
                                {{ __('Log in') }}
                            </x-stark-button>
                        @endauth
                    </nav>
                @endif
            </header>

            <main class="flex flex-1 items-center py-10">
                <div class="grid w-full gap-6 lg:grid-cols-12 lg:items-start">
                    <div class="space-y-5 lg:col-span-7">
                        <x-status-badge variant="accent">Resolución 948 de 2026</x-status-badge>

                        {{-- unslop-anything-ignore heavy-weight --}}
                        <h1 class="font-display text-4xl font-black leading-tight tracking-tight text-stark-dark sm:text-5xl">
                            Gestión clínica ambulatoria clara para IPS y consultorios en Colombia
                        </h1>

                        <p class="max-w-xl text-base leading-relaxed text-stark-muted">
                            Historia clínica electrónica inmutable, agenda con especialistas visitantes recurrentes, validación FEV-RIPS ante MUV y sincronización administrativa aislada con Fluvia ERP.
                        </p>

                        <div class="flex flex-wrap items-center gap-3 pt-2">
                            @auth
                                <x-stark-button variant="brand" size="lg" :href="route('dashboard')">
                                    Ir al panel clínico
                                </x-stark-button>
                            @else
                                @if (Route::has('login'))
                                    <x-stark-button variant="brand" size="lg" :href="route('login')">
                                        Ingresar al consultorio
                                    </x-stark-button>
                                @endif
                            @endauth
                        </div>
                    </div>

                    <div class="lg:col-span-5">
                        <x-stark-card>
                            <x-slot:header>
                                <div class="flex items-center justify-between">
                                    <span class="font-display text-sm font-bold">Pilares del sistema</span>
                                    <span class="font-mono text-xs text-stark-border tabular-nums">MVP</span>
                                </div>
                            </x-slot:header>

                            <ul class="divide-y-2 divide-stark-border text-sm">
                                <li class="flex items-start justify-between gap-4 pb-3">
                                    <div>
                                        <p class="font-display font-bold text-stark-dark">HCE en 3 columnas</p>
                                        <p class="mt-0.5 text-stark-muted">Alergias permanentes, SOAP, CIE-10/11 y cierre con hash SHA-256</p>
                                    </div>
                                    <x-status-badge variant="success">Inmutable</x-status-badge>
                                </li>
                                <li class="flex items-start justify-between gap-4 py-3">
                                    <div>
                                        <p class="font-display font-bold text-stark-dark">Agenda y visitantes</p>
                                        <p class="mt-0.5 text-stark-muted">Jornadas recurrentes con bloqueo transaccional y Google Calendar sin PHI</p>
                                    </div>
                                    <x-status-badge variant="alt">Visitante</x-status-badge>
                                </li>
                                <li class="flex items-start justify-between gap-4 pt-3">
                                    <div>
                                        <p class="font-display font-bold text-stark-dark">FEV-RIPS y Fluvia ERP</p>
                                        <p class="mt-0.5 text-stark-muted">Control de 22 días hábiles, CUV y caja/cartera separada</p>
                                    </div>
                                    <x-status-badge variant="info">CUV</x-status-badge>
                                </li>
                            </ul>
                        </x-stark-card>
                    </div>
                </div>
            </main>
        </div>
    </body>
</html>
