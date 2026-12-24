<section class="flex w-full flex-col gap-6">
    @php
        $metrics = $this->metrics;
    @endphp

    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            {{-- unslop-anything-ignore heavy-weight --}}
            <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">
                Gestión de clientes (Tenants)
            </h1>
            <p class="mt-1 text-sm text-stark-muted">
                Administración central de IPS, planes SaaS, subdominios y ciclo de vida
            </p>
        </div>

        @can('create', \App\Models\Tenant::class)
            <x-stark-button :href="route('landlord.tenants.create')" wire:navigate variant="brand" size="sm" data-test="start-create-tenant">
                <flux:icon.plus class="size-4" />
                Nueva clínica
            </x-stark-button>
        @endcan
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface px-4 py-3 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-muted">Clínicas activas</p>
            <p class="mt-1 font-display text-2xl font-bold tabular-nums text-stark-dark">{{ $metrics['active_tenants'] }}</p>
        </div>
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface px-4 py-3 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-muted">En prueba (Trial)</p>
            <p class="mt-1 font-display text-2xl font-bold tabular-nums text-stark-accent">{{ $metrics['trial_tenants'] }}</p>
        </div>
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface px-4 py-3 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-muted">Suspendidas</p>
            <p class="mt-1 font-display text-2xl font-bold tabular-nums text-stark-danger">{{ $metrics['suspended_tenants'] }}</p>
        </div>
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface px-4 py-3 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-muted">MRR estimado (COP)</p>
            <p class="mt-1 font-mono text-xl font-bold tabular-nums text-stark-dark">
                $ {{ number_format($metrics['estimated_mrr_cop'], 0, ',', '.') }}
            </p>
        </div>
    </div>

    @if ($suspendingTenantId !== null)
        <x-stark-card>
            <x-slot:header>
                <span class="font-display text-sm font-bold text-stark-danger">Confirmar suspensión de clínica</span>
            </x-slot:header>

            <form wire:submit="confirmSuspend" class="space-y-4">
                <p class="text-xs text-stark-muted">
                    La suspensión bloquea de inmediato el acceso al subdominio (HTTP 423) manteniendo cifrada e intacta toda la historia clínica (Res. 1995/1999).
                </p>
                <x-stark-input
                    name="suspensionReason"
                    wire:model="suspensionReason"
                    label="Motivo de suspensión (registrado en bitácora Landlord)"
                    placeholder="Ej. Solicitud de administración IPS / incumplimiento contractual"
                    required
                />
                <div class="flex justify-end gap-2">
                    <x-stark-button type="button" variant="white" size="sm" wire:click="$set('suspendingTenantId', null)">
                        Cancelar
                    </x-stark-button>
                    <x-stark-button type="submit" variant="danger" size="sm" data-test="confirm-suspend-tenant">
                        Suspender clínica
                    </x-stark-button>
                </div>
            </form>
        </x-stark-card>
    @endif

    <x-stark-card contentClass="p-4">
        <div class="grid gap-4 sm:grid-cols-4">
            <div class="sm:col-span-2">
                <x-stark-search
                    name="search"
                    wire:model.live.debounce.200ms="search"
                    placeholder="Buscar por nombre, NIT, REPS, subdominio o ciudad..."
                    ariaLabel="Buscar clientes o clínicas"
                />
            </div>

            <x-stark-select name="statusFilter" wire:model.live="statusFilter" aria-label="Filtrar por estado">
                <option value="all">Estado: Todos</option>
                @foreach (\App\Enums\TenantStatus::cases() as $status)
                    <option value="{{ $status->value }}">{{ $status->label() }}</option>
                @endforeach
            </x-stark-select>

            <x-stark-select name="planFilter" wire:model.live="planFilter" aria-label="Filtrar por plan SaaS">
                <option value="all">Plan: Todos</option>
                @foreach ($this->plans as $planOption)
                    <option value="{{ $planOption->id }}">{{ $planOption->name }}</option>
                @endforeach
            </x-stark-select>
        </div>
    </x-stark-card>

    <x-stark-card contentClass="p-0">
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-sm">
                <thead>
                    <tr class="border-b-2 border-stark-dark bg-stark-surface2 text-stark-text">
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Clínica / IPS</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">NIT / REPS</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Subdominio</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Plan / Ciclo</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Estado</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Usuarios</th>
                        <th class="px-4 py-3 text-right font-display text-xs font-bold uppercase tracking-wider">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y-2 divide-stark-border">
                    @forelse ($this->tenants as $tenant)
                        @php
                            $sub = $tenant->currentSubscription;
                            $maxUsers = $sub?->quota_overrides['max_users'] ?? $sub?->plan?->max_users;
                        @endphp
                        <tr wire:key="tenant-row-{{ $tenant->id }}" class="transition-colors hover:bg-stark-surface2/60">
                            <td class="px-4 py-3">
                                <p class="font-display font-bold text-stark-dark">{{ $tenant->name }}</p>
                                @if ($tenant->city)
                                    <p class="text-xs text-stark-muted">{{ $tenant->city }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 font-mono text-xs tabular-nums">
                                <p class="font-semibold text-stark-dark">{{ $tenant->nit }}</p>
                                <p class="text-stark-muted">REPS {{ $tenant->reps_code ?? 'Pendiente' }}</p>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-stark-text">
                                {{ $tenant->subdomain }}.{{ config('tenancy.base_domain') }}
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <p class="font-medium text-stark-dark">{{ $sub?->plan?->name ?? 'Sin plan' }}</p>
                                @if ($sub)
                                    <p class="font-mono text-[11px] tabular-nums text-stark-muted">
                                        {{ $sub->billing_cycle->label() }} · $ {{ number_format((float) $sub->price_agreed_cop, 0, ',', '.') }}
                                    </p>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <x-status-badge :variant="$tenant->status->badgeVariant()">
                                    {{ $tenant->status->label() }}
                                </x-status-badge>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs tabular-nums text-stark-dark">
                                {{ $tenant->active_users_count ?? 0 }} / {{ $maxUsers ?? '∞' }}
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex flex-wrap justify-end gap-1.5">
                                    <x-stark-button
                                        :href="route('landlord.tenants.show', ['tenant' => $tenant])"
                                        wire:navigate
                                        variant="secondary"
                                        size="sm"
                                        data-test="view-tenant-{{ $tenant->id }}"
                                    >
                                        Ver 360°
                                    </x-stark-button>
                                    @can('update', $tenant)
                                        <x-stark-button
                                            :href="route('landlord.tenants.edit', ['tenant' => $tenant])"
                                            wire:navigate
                                            variant="white"
                                            size="sm"
                                        >
                                            Editar
                                        </x-stark-button>
                                    @endcan
                                    @can('transitionStatus', $tenant)
                                        @if ($tenant->status->allowsAccess())
                                            <x-stark-button
                                                type="button"
                                                variant="danger"
                                                size="sm"
                                                wire:click="openSuspendModal({{ $tenant->id }})"
                                                data-test="suspend-tenant-{{ $tenant->id }}"
                                            >
                                                Suspender
                                            </x-stark-button>
                                        @elseif ($tenant->status === \App\Enums\TenantStatus::Suspended)
                                            <x-stark-button
                                                type="button"
                                                variant="brand"
                                                size="sm"
                                                wire:click="reactivateTenant({{ $tenant->id }})"
                                                data-test="reactivate-tenant-{{ $tenant->id }}"
                                            >
                                                Reactivar
                                            </x-stark-button>
                                        @endif
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-sm text-stark-muted">
                                No hay clientes coincidentes con los filtros aplicados.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($this->tenants->hasPages())
            <div class="border-t-2 border-stark-border px-4 py-3">
                {{ $this->tenants->links() }}
            </div>
        @endif
    </x-stark-card>
</section>
