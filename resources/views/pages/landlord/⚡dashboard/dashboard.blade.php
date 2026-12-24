<section class="flex w-full flex-col gap-6">
    @php
        $metrics = $this->metrics;
    @endphp

    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            {{-- unslop-anything-ignore heavy-weight --}}
            <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">
                Consola Landlord SaaS
            </h1>
            <p class="mt-1 text-sm text-stark-muted">
                Control central de clínicas, planes SaaS, suscripciones y auditoría operativa sin PHI
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <x-stark-button :href="route('landlord.planes.index')" wire:navigate variant="white" size="sm">
                Planes SaaS ({{ $this->activePlansCount }})
            </x-stark-button>
            @can('create', \App\Models\Tenant::class)
                <x-stark-button :href="route('landlord.tenants.create')" wire:navigate variant="brand" size="sm" data-test="landlord-new-tenant">
                    <flux:icon.plus class="size-4" />
                    Nueva clínica
                </x-stark-button>
            @endcan
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface p-4 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-muted">Clínicas activas</p>
            <p class="mt-1 font-display text-3xl font-bold tabular-nums text-stark-dark">{{ $metrics['active_tenants'] }}</p>
            <p class="mt-1 text-xs text-stark-success">{{ $metrics['total_active_users'] }} usuarios activos en plataforma</p>
        </div>

        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface p-4 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-muted">En prueba (Trial)</p>
            <p class="mt-1 font-display text-3xl font-bold tabular-nums text-stark-dark">{{ $metrics['trial_tenants'] }}</p>
            <p class="mt-1 text-xs text-stark-accent">{{ $metrics['expiring_trials_count'] }} vencen en los próximos 7 días</p>
        </div>

        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface p-4 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-muted">Suspendidas / En gracia</p>
            <p class="mt-1 font-display text-3xl font-bold tabular-nums text-stark-danger">{{ $metrics['suspended_tenants'] }}</p>
            <p class="mt-1 text-xs text-stark-muted">{{ $metrics['past_due_count'] }} en ventana de gracia · {{ $metrics['archived_tenants'] }} archivadas</p>
        </div>

        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface p-4 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-muted">MRR estimado (Fluvia Auto)</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-stark-dark">
                $ {{ number_format($metrics['estimated_mrr_cop'], 0, ',', '.') }}
            </p>
            <p class="mt-1 text-xs text-stark-muted">COP / mes equivalente</p>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-12">
        <div class="lg:col-span-7">
            <x-stark-card contentClass="p-0">
                <x-slot:header>
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-display text-sm font-bold">Clínicas recientes</span>
                        <x-stark-button :href="route('landlord.tenants.index')" wire:navigate variant="white" size="sm">
                            Ver directorio completo
                        </x-stark-button>
                    </div>
                </x-slot:header>

                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-sm">
                        <thead>
                            <tr class="border-b-2 border-stark-dark bg-stark-surface2 text-stark-text">
                                <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Clínica</th>
                                <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Plan</th>
                                <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Estado</th>
                                <th class="px-4 py-2.5 text-right font-display text-xs font-bold uppercase tracking-wider">Acción</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y-2 divide-stark-border">
                            @forelse ($this->recentTenants as $tenant)
                                <tr wire:key="dash-tenant-{{ $tenant->id }}" class="hover:bg-stark-surface2/60">
                                    <td class="px-4 py-2.5">
                                        <p class="font-display font-bold text-stark-dark">{{ $tenant->name }}</p>
                                        <p class="font-mono text-xs tabular-nums text-stark-muted">{{ $tenant->subdomain }}.{{ config('tenancy.base_domain') }}</p>
                                    </td>
                                    <td class="px-4 py-2.5 text-xs text-stark-text">
                                        {{ $tenant->currentSubscription?->plan?->name ?? 'Sin plan asignado' }}
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <x-status-badge :variant="$tenant->status->badgeVariant()">
                                            {{ $tenant->status->label() }}
                                        </x-status-badge>
                                    </td>
                                    <td class="px-4 py-2.5 text-right">
                                        <x-stark-button :href="route('landlord.tenants.show', ['tenant' => $tenant])" wire:navigate variant="white" size="sm">
                                            Ver 360°
                                        </x-stark-button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-4 py-6 text-center text-sm text-stark-muted">
                                        No hay clínicas registradas aún.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-stark-card>
        </div>

        <div class="space-y-6 lg:col-span-5">
            <x-stark-card>
                <x-slot:header>
                    <span class="font-display text-sm font-bold">Pruebas próximas a vencer (14 días)</span>
                </x-slot:header>

                <div class="space-y-2 text-xs">
                    @forelse ($this->expiringTrials as $trialSub)
                        <div wire:key="trial-{{ $trialSub->id }}" class="flex items-center justify-between gap-2 rounded-sm border-2 border-stark-border bg-stark-surface2 px-3 py-2">
                            <div>
                                <p class="font-display font-bold text-stark-dark">{{ $trialSub->tenant?->name ?? 'Clínica' }}</p>
                                <p class="font-mono text-[11px] tabular-nums text-stark-muted">
                                    Vence {{ $trialSub->trial_ends_at?->setTimezone('America/Bogota')->format('Y-m-d') }}
                                </p>
                            </div>
                            @if ($trialSub->tenant)
                                <x-stark-button :href="route('landlord.tenants.show', ['tenant' => $trialSub->tenant])" wire:navigate variant="white" size="sm">
                                    Gestionar
                                </x-stark-button>
                            @endif
                        </div>
                    @empty
                        <p class="text-stark-muted">No hay pruebas próximas a expirar.</p>
                    @endforelse
                </div>
            </x-stark-card>

            <x-stark-card>
                <x-slot:header>
                    <span class="font-display text-sm font-bold">Actividad reciente del Landlord</span>
                </x-slot:header>

                <div class="space-y-2 text-xs">
                    @forelse ($this->recentAuditLogs as $log)
                        <div wire:key="audit-{{ $log->id }}" class="rounded-sm border border-stark-border bg-stark-surface2 px-3 py-2">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-display font-bold text-stark-dark">{{ $log->action->label() }}</span>
                                <span class="font-mono text-[11px] tabular-nums text-stark-muted">
                                    {{ $log->occurred_at->setTimezone('America/Bogota')->format('m-d H:i') }}
                                </span>
                            </div>
                            <p class="mt-0.5 text-stark-muted">
                                {{ $log->actor?->name ?? 'Sistema' }}
                                @if ($log->targetTenant)
                                    · {{ $log->targetTenant->subdomain }}
                                @endif
                            </p>
                        </div>
                    @empty
                        <p class="text-stark-muted">Sin eventos registrados en la bitácora del Landlord.</p>
                    @endforelse
                </div>
            </x-stark-card>
        </div>
    </div>
</section>
