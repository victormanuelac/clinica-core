<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-stark-bg text-stark-text antialiased">
        <div class="flex min-h-svh flex-col items-center justify-center gap-6 bg-stark-bg p-6 md:p-10">
            <div class="flex w-full max-w-md flex-col gap-5">
                <a href="{{ route('home') }}" class="flex items-center justify-center gap-3 font-display text-lg font-bold text-stark-dark focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark rounded-[6px]" wire:navigate>
                    <span class="flex size-10 items-center justify-center rounded-[6px] border-[2.5px] border-stark-dark bg-stark-brand text-stark-surface shadow-brutal-sm">
                        <x-app-logo-icon class="size-5 text-stark-surface" />
                    </span>
                    <span>{{ config('app.name', 'App Clínica') }}</span>
                </a>
                <x-stark-card contentClass="p-6 sm:p-8">
                    {{ $slot }}
                </x-stark-card>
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
