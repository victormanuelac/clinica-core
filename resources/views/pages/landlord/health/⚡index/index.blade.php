@php
    $kpis = $this->systemKpis;
@endphp

<section class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            {{-- unslop-anything-ignore heavy-weight --}}
            <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">
                Salud de plataforma y cumplimiento agregado
            </h1>
            <p class="mt-1 text-sm text-stark-muted">
                Monitoreo multi-tenant de colas, fallos de integración y vencimientos MUV 22 días hábiles (métricas agregadas · Cero PHI)
            </p>
        </div>
        <x-status-badge variant="info">Cero PHI · Agregado</x-status-badge>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface p-4 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-muted">Jobs fallidos (Cola)</p>
            <p class="mt-1 font-display text-3xl font-bold tabular-nums {{ $kpis['failed_jobs'] > 0 ? 'text-stark-danger' : 'text-stark-success' }}">
                {{ $kpis['failed_jobs'] }}
            </p>
        </div>

        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface p-4 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-muted">RIPS en rojo 22d (Global)</p>
            <p class="mt-1 font-display text-3xl font-bold tabular-nums {{ $kpis['global_rips_red'] > 0 ? 'text-stark-danger' : 'text-stark-dark' }}">
                {{ $kpis['global_rips_red'] }}
            </p>
        </div>

        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface p-4 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-muted">Fallos Fluvia clínico (24h)</p>
            <p class="mt-1 font-display text-3xl font-bold tabular-nums {{ $kpis['global_fluvia_failed_24h'] > 0 ? 'text-stark-accent' : 'text-stark-dark' }}">
                {{ $kpis['global_fluvia_failed_24h'] }}
            </p>
        </div>

        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface p-4 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-muted">Pruebas por vencer (<= 7d)</p>
            <p class="mt-1 font-display text-3xl font-bold tabular-nums text-stark-dark">
                {{ $kpis['expiring_trials'] }}
            </p>
        </div>
    </div>

    <x-stark-card contentClass="p-0">
        <x-slot:header>
            <span class="font-display text-sm font-bold">Semáforo operativo por clínica (sin datos de pacientes)</span>
        </x-slot:header>

        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-sm">
                <thead>
                    <tr class="border-b-2 border-stark-dark bg-stark-surface2 text-stark-text">
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Clínica</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Plan / Estado</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">MUV Rojo / Naranja</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Fluvia fallos 24h</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Facturas SaaS mora</th>
                        <th class="px-4 py-3 text-right font-display text-xs font-bold uppercase tracking-wider">Ficha</th>
                    </tr>
                </thead>
                <tbody class="divide-y-2 divide-stark-border">
                    @forelse ($this->clinicHealthRows as $row)
                        <tr wire:key="health-row-{{ $row['tenant_id'] }}" class="hover:bg-stark-surface2/60">
                            <td class="px-4 py-3">
                                <p class="font-display font-bold text-stark-dark">{{ $row['name'] }}</p>
                                <p class="font-mono text-xs text-stark-muted">{{ $row['subdomain'] }}</p>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <p class="font-medium text-stark-text">{{ $row['plan_name'] }}</p>
                                <x-status-badge :variant="$row['status_variant']">{{ $row['status_label'] }}</x-status-badge>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs tabular-nums">
                                <span class="{{ $row['rips_red_count'] > 0 ? 'font-bold text-stark-danger' : 'text-stark-muted' }}">{{ $row['rips_red_count'] }} rojo</span>
                                ·
                                <span class="{{ $row['rips_orange_count'] > 0 ? 'font-bold text-stark-accent' : 'text-stark-muted' }}">{{ $row['rips_orange_count'] }} nar.</span>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs font-bold tabular-nums {{ $row['fluvia_failed_24h'] > 0 ? 'text-stark-danger' : 'text-stark-success' }}">
                                {{ $row['fluvia_failed_24h'] }}
                            </td>
                            <td class="px-4 py-3 font-mono text-xs font-bold tabular-nums {{ $row['overdue_saas_invoices'] > 0 ? 'text-stark-danger' : 'text-stark-success' }}">
                                {{ $row['overdue_saas_invoices'] }}
                            </td>
                            <td class="px-4 py-3 text-right">
                                <x-stark-button :href="route('landlord.tenants.show', ['tenant' => $row['tenant_id']])" wire:navigate variant="white" size="sm">
                                    Ver 360°
                                </x-stark-button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-sm text-stark-muted">
                                Sin clínicas registradas.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-stark-card>
</section>
