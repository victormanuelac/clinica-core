<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-stark-bg text-stark-text antialiased">
        <flux:sidebar sticky collapsible="mobile" class="border-e-[2.5px] border-stark-dark bg-stark-surface">
            <flux:sidebar.header class="border-b-2 border-stark-border pb-3">
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <div class="px-2 pt-2">
                <livewire:command-palette />
            </div>

            <flux:sidebar.nav>
                <flux:sidebar.group :heading="__('Clínica')" class="grid">
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        {{ __('Dashboard') }}
                    </flux:sidebar.item>

                    @if (! app(\App\Support\Tenancy\TenantContext::class)->check() && auth()->user()?->isLandlord())
                        <flux:sidebar.item icon="building-office-2" :href="route('landlord.dashboard')" :current="request()->routeIs('landlord.*')" wire:navigate>
                            Panel Landlord
                        </flux:sidebar.item>
                    @endif

                    @if (app(\App\Support\Tenancy\TenantContext::class)->check())
                        @can('viewAny', \App\Models\Appointment::class)
                            <flux:sidebar.item icon="calendar-days" :href="route('agenda.index')" :current="request()->routeIs('agenda.index')" wire:navigate>
                                Agenda clínica
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="calendar" :href="route('agenda.general')" :current="request()->routeIs('agenda.general')" wire:navigate>
                                Calendario y MUV
                            </flux:sidebar.item>
                        @endcan

                        @can('viewAny', \App\Models\ClinicScheduleSetting::class)
                            <flux:sidebar.item icon="adjustments-horizontal" :href="route('agenda.settings')" :current="request()->routeIs('agenda.settings')" wire:navigate>
                                Ajustes de agenda
                            </flux:sidebar.item>
                        @endcan

                        @if (auth()->user()?->can('viewAny', \App\Models\Professional::class) || auth()->user()?->can('viewAny', \App\Models\SpecialistVisitSchedule::class))
                            <flux:sidebar.item icon="user-group" :href="route('professionals.index')" :current="request()->routeIs('professionals.*', 'specialists.*')" wire:navigate>
                                Médicos y especialistas
                            </flux:sidebar.item>
                        @endif

                        @can('viewAny', \App\Models\ConsultingRoom::class)
                            <flux:sidebar.item icon="building-office-2" :href="route('consulting-rooms.index')" :current="request()->routeIs('consulting-rooms.*')" wire:navigate>
                                Consultorios
                            </flux:sidebar.item>
                        @endcan

                        @can('viewAny', \App\Models\User::class)
                            <flux:sidebar.item icon="users" :href="route('users.index')" :current="request()->routeIs('users.*')" wire:navigate>
                                Usuarios y roles
                            </flux:sidebar.item>
                        @endcan

                        @can('viewAny', \App\Models\ClinicalEncounter::class)
                            <flux:sidebar.item icon="clipboard-document-list" :href="route('hce.index')" :current="request()->routeIs('hce.*')" wire:navigate>
                                Historia clínica (HCE)
                            </flux:sidebar.item>
                        @endcan

                        @can('viewAny', \App\Models\Patient::class)
                            <flux:sidebar.item icon="users" :href="route('patients.index')" :current="request()->routeIs('patients.*')" wire:navigate>
                                Pacientes
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="book-open-text" :href="route('catalogs.index')" :current="request()->routeIs('catalogs.*')" wire:navigate>
                                Catálogos CIE / CUPS
                            </flux:sidebar.item>
                        @endcan

                        @can('viewAny', \App\Models\PayerContract::class)
                            <flux:sidebar.item icon="document-text" :href="route('contracts.index')" :current="request()->routeIs('contracts.*')" wire:navigate>
                                Contratos CUCON
                            </flux:sidebar.item>
                        @endcan

                        @php
                            $activeTenantModel = app(\App\Support\Tenancy\TenantContext::class)->get();
                            $hasRipsFeature = $activeTenantModel === null || app(\App\Services\Tenancy\TenantFeatureService::class)->hasFeature($activeTenantModel, 'rips_muv');
                        @endphp

                        @if ($hasRipsFeature)
                            @can('viewAny', \App\Models\RipsTransmission::class)
                                <flux:sidebar.item icon="shield-check" :href="route('rips.index')" :current="request()->routeIs('rips.*')" wire:navigate>
                                    FEV-RIPS y Fluvia
                                </flux:sidebar.item>
                            @endcan
                        @endif

                        @can('viewAny', \App\Models\AuditLog::class)
                            <flux:sidebar.item icon="eye" :href="route('audit.index')" :current="request()->routeIs('audit.*')" wire:navigate>
                                Auditoría clínica
                            </flux:sidebar.item>
                        @endcan

                        <flux:sidebar.item icon="lifebuoy" :href="route('support.index')" :current="request()->routeIs('support.*')" wire:navigate>
                            Ayuda y soporte
                        </flux:sidebar.item>
                    @endif

                    <flux:sidebar.item icon="cog-6-tooth" :href="route('profile.edit')" :current="request()->routeIs('profile.edit', 'security.edit', 'appearance.edit', 'clinic-settings.edit')" wire:navigate>
                        {{ __('Settings') }}
                    </flux:sidebar.item>
                </flux:sidebar.group>
            </flux:sidebar.nav>

            <flux:spacer />

            @if (app(\App\Support\Tenancy\TenantContext::class)->check())
                <div class="mb-2">
                    <livewire:contextual-help-drawer />
                </div>
            @endif

            <div class="mx-2 mb-3 rounded-[6px] border-2 border-stark-dark bg-stark-surface2 p-3 text-xs text-stark-text shadow-brutal-sm">
                <p class="font-display font-bold text-stark-dark">Res. 948 / 2026</p>
                <p class="mt-0.5 text-stark-muted">Plazo radicación MUV: <span class="font-mono font-semibold tabular-nums text-stark-text">22 días hábiles</span></p>
            </div>

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="border-b-[2.5px] border-stark-dark bg-stark-surface lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu class="border-2 border-stark-dark bg-stark-surface shadow-brutal-lg">
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate font-display text-stark-text">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate text-stark-muted">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        @if (app(\App\Support\Tenancy\TenantContext::class)->check())
            <livewire:platform-incident-banner />
        @endif

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
