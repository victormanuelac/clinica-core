<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', ['title' => $title ?? 'Panel Landlord'])
    </head>
    <body class="min-h-screen bg-stark-bg text-stark-text antialiased">
        <flux:sidebar sticky collapsible="mobile" class="border-e-[2.5px] border-stark-dark bg-stark-surface">
            <flux:sidebar.header class="border-b-2 border-stark-border pb-3">
                <a href="{{ route('landlord.dashboard') }}" wire:navigate class="flex flex-col gap-1 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark">
                    <span class="font-display text-base font-bold tracking-tight text-stark-dark">CLINICA CORE</span>
                    <span class="inline-flex w-fit items-center rounded-xs border-2 border-stark-dark bg-stark-dark px-2 py-0.5 font-mono text-[11px] font-bold text-stark-surface">
                        Landlord Central
                    </span>
                </a>
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                <flux:sidebar.group heading="Administración SaaS" class="grid">
                    <flux:sidebar.item
                        icon="home"
                        :href="route('landlord.dashboard')"
                        :current="request()->routeIs('landlord.dashboard')"
                        wire:navigate
                    >
                        Resumen global
                    </flux:sidebar.item>

                    <flux:sidebar.item
                        icon="building-office-2"
                        :href="route('landlord.tenants.index')"
                        :current="request()->routeIs('landlord.tenants.*')"
                        wire:navigate
                    >
                        Clientes / Clínicas
                    </flux:sidebar.item>

                    <flux:sidebar.item
                        icon="squares-2x2"
                        :href="route('landlord.planes.index')"
                        :current="request()->routeIs('landlord.planes.*')"
                        wire:navigate
                    >
                        Planes SaaS
                    </flux:sidebar.item>

                    <flux:sidebar.item
                        icon="banknotes"
                        :href="route('landlord.billing.index')"
                        :current="request()->routeIs('landlord.billing.*')"
                        wire:navigate
                    >
                        Facturación Fluvia
                    </flux:sidebar.item>

                    <flux:sidebar.item
                        icon="book-open-text"
                        :href="route('landlord.catalogs.index')"
                        :current="request()->routeIs('landlord.catalogs.*')"
                        wire:navigate
                    >
                        Catálogos globales
                    </flux:sidebar.item>

                    <flux:sidebar.item
                        icon="heart"
                        :href="route('landlord.health.index')"
                        :current="request()->routeIs('landlord.health.*')"
                        wire:navigate
                    >
                        Salud del sistema
                    </flux:sidebar.item>

                    <flux:sidebar.item
                        icon="lifebuoy"
                        :href="route('landlord.support.index')"
                        :current="request()->routeIs('landlord.support.*')"
                        wire:navigate
                    >
                        Soporte técnico
                    </flux:sidebar.item>

                    <flux:sidebar.item
                        icon="exclamation-triangle"
                        :href="route('landlord.incidents.index')"
                        :current="request()->routeIs('landlord.incidents.*')"
                        wire:navigate
                    >
                        Incidentes globales
                    </flux:sidebar.item>

                    <flux:sidebar.item
                        icon="book-open"
                        :href="route('landlord.help.index')"
                        :current="request()->routeIs('landlord.help.*')"
                        wire:navigate
                    >
                        Centro de ayuda
                    </flux:sidebar.item>

                    <flux:sidebar.item
                        icon="light-bulb"
                        :href="route('landlord.suggestions.index')"
                        :current="request()->routeIs('landlord.suggestions.*')"
                        wire:navigate
                    >
                        Sugerencias
                    </flux:sidebar.item>

                    <flux:sidebar.item
                        icon="eye"
                        :href="route('landlord.audit.index')"
                        :current="request()->routeIs('landlord.audit.*')"
                        wire:navigate
                    >
                        Auditoría Landlord
                    </flux:sidebar.item>

                    <flux:sidebar.item
                        icon="cog-6-tooth"
                        :href="route('security.edit')"
                        :current="request()->routeIs('profile.edit', 'security.edit', 'appearance.edit')"
                        wire:navigate
                    >
                        Seguridad y cuenta
                    </flux:sidebar.item>
                </flux:sidebar.group>
            </flux:sidebar.nav>

            <flux:spacer />

            <div class="mx-2 mb-3 rounded-[6px] border-2 border-stark-dark bg-stark-surface2 p-3 text-xs text-stark-text shadow-brutal-sm">
                <p class="font-display font-bold text-stark-dark">Cero PHI · Ley 1581</p>
                <p class="mt-0.5 text-stark-muted">
                    Consola SaaS aislada sin acceso a historias clínicas ni datos de pacientes.
                </p>
            </div>

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <flux:header class="border-b-[2.5px] border-stark-dark bg-stark-surface lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />
            <flux:spacer />
            <span class="font-display text-sm font-bold text-stark-dark">Landlord Central</span>
        </flux:header>

        <flux:main>
            {{ $slot }}
        </flux:main>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
