<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-stark-bg text-stark-text antialiased">
        <div class="relative grid min-h-dvh flex-col items-center justify-center px-6 sm:px-0 lg:max-w-none lg:grid-cols-2 lg:px-0">
            <div class="relative hidden h-full flex-col border-e-[2.5px] border-stark-dark bg-stark-dark p-10 text-stark-surface lg:flex">
                <a href="{{ route('home') }}" class="relative z-20 flex items-center gap-3 font-display text-lg font-bold text-stark-surface focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-surface rounded-[6px]" wire:navigate>
                    <span class="flex size-10 items-center justify-center rounded-[6px] border-2 border-stark-surface bg-stark-brand text-stark-surface">
                        <x-app-logo-icon class="size-5 text-stark-surface" />
                    </span>
                    <span>{{ config('app.name', 'App Clínica') }}</span>
                </a>

                <div class="relative z-20 mt-auto space-y-3 border-t-2 border-stark-surface/20 pt-6">
                    <p class="font-display text-xl font-bold leading-snug text-stark-surface">
                        Historia clínica inmutable, agenda médica y FEV-RIPS en un solo flujo ambulatorio
                    </p>
                    <p class="text-sm text-stark-border">
                        Cumplimiento Resolución 948 de 2026, Ley 1581 de 2012 e integración segura con Fluvia ERP
                    </p>
                </div>
            </div>

            <div class="w-full p-6 lg:p-10">
                <div class="mx-auto flex w-full max-w-md flex-col justify-center gap-6">
                    <a href="{{ route('home') }}" class="flex items-center justify-center gap-3 font-display text-lg font-bold text-stark-dark lg:hidden" wire:navigate>
                        <span class="flex size-9 items-center justify-center rounded-[6px] border-2 border-stark-dark bg-stark-brand text-stark-surface shadow-brutal-sm">
                            <x-app-logo-icon class="size-5 text-stark-surface" />
                        </span>
                        <span>{{ config('app.name', 'App Clínica') }}</span>
                    </a>
                    <x-stark-card contentClass="p-6 sm:p-8">
                        {{ $slot }}
                    </x-stark-card>
                </div>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
