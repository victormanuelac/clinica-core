@php
    $activeTenant = app(\App\Support\Tenancy\TenantContext::class)->get();
    $hasActiveTenant = $activeTenant !== null;
    $urgentRips = $hasActiveTenant && auth()->user()?->can('viewAny', \App\Models\RipsTransmission::class)
        ? app(\App\Services\Rips\RipsDeadlineAlertService::class)->urgentSummaryForActiveTenant()
        : ['urgent_count' => 0, 'red_count' => 0, 'orange_count' => 0, 'items' => []];
    $activeSub = $hasActiveTenant && auth()->user()?->hasRole(\App\Enums\ClinicRole::AdminIps->value)
        ? $activeTenant->currentSubscription()->first()
        : null;
    $isInBillingGrace = $activeSub !== null && $activeSub->status === \App\Enums\SubscriptionStatus::PastDue;
    $graceOverdueInvoice = $isInBillingGrace
        ? \App\Models\SaasInvoice::query()
            ->where('tenant_subscription_id', $activeSub->id)
            ->where('status', \App\Enums\SaasInvoiceStatus::Overdue->value)
            ->latest('due_date')
            ->first()
        : null;
@endphp

<x-layouts::app :title="__('Dashboard')">
    <div class="flex h-full w-full flex-1 flex-col gap-6">
        @if ($isInBillingGrace && $activeSub)
            <div
                role="alert"
                data-test="dashboard-saas-grace-alert"
                class="flex flex-wrap items-center justify-between gap-3 rounded-[6px] border-[2.5px] border-stark-dark bg-stark-warning-bg px-4 py-3 text-xs text-stark-dark shadow-brutal-sm"
            >
                <div class="space-y-1">
                    <p class="font-display text-sm font-bold text-stark-dark">
                        Aviso de facturación SaaS (Período de gracia activo)
                    </p>
                    <p class="text-stark-text">
                        @if ($graceOverdueInvoice)
                            Factura <span class="font-mono font-bold">{{ $graceOverdueInvoice->invoice_number ?? $graceOverdueInvoice->uuid }}</span> vencida el <span class="font-mono tabular-nums">{{ $graceOverdueInvoice->due_date->toDateString() }}</span>.
                        @else
                            Tu suscripción presenta una factura SaaS vencida.
                        @endif
                        @if ($activeSub->grace_ends_at)
                            Fecha límite de gracia antes de suspensión automática: <strong class="font-mono tabular-nums">{{ $activeSub->grace_ends_at->setTimezone('America/Bogota')->format('Y-m-d') }}</strong>.
                        @endif
                    </p>
                </div>
                <x-status-badge variant="warning">Solo visible para Admin IPS</x-status-badge>
            </div>
        @endif

        @if ($urgentRips['urgent_count'] > 0)
            <div
                role="alert"
                data-test="dashboard-rips-escalation"
                class="flex flex-wrap items-center justify-between gap-3 rounded-[6px] border-[2.5px] border-stark-dark bg-stark-danger-bg px-4 py-3 text-xs text-stark-danger shadow-brutal-sm"
            >
                <div class="space-y-1">
                    <p class="font-display text-sm font-bold text-stark-danger">
                        Escalamiento urgente FEV-RIPS (Plazo legal 22 días hábiles): {{ $urgentRips['urgent_count'] }} factura(s) en riesgo de glosa
                    </p>
                    <p class="text-stark-dark">
                        Críticas (rojo): <strong class="font-mono tabular-nums">{{ $urgentRips['red_count'] }}</strong>
                        · Alerta activa (naranja): <strong class="font-mono tabular-nums">{{ $urgentRips['orange_count'] }}</strong>
                        · Facturas: <span class="font-mono">{{ implode(', ', array_column($urgentRips['items'], 'invoice_number')) }}</span>
                    </p>
                </div>
                <x-stark-button variant="danger" size="sm" :href="route('rips.index')" wire:navigate>
                    Atender tablero RIPS
                </x-stark-button>
            </div>
        @endif

        <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
            <div>
                {{-- unslop-anything-ignore heavy-weight --}}
                <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">
                    Panel clínico
                </h1>
                <p class="mt-1 text-sm text-stark-muted">
                    Operación ambulatoria multi-tenant, HCE inmutable, FEV-RIPS Res. 948/2026 e integración BFF con Fluvia ERP
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if ($hasActiveTenant)
                    <x-status-badge variant="success">Multi-tenant activo</x-status-badge>
                @else
                    <x-status-badge variant="neutral">Dominio central</x-status-badge>
                @endif
                <x-status-badge variant="info">Res. 948 / 2026</x-status-badge>
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-3">
            <x-stark-card>
                <p class="text-xs font-medium text-stark-muted">Aislamiento por clínica</p>
                <p class="mt-2 font-display text-2xl font-bold tabular-nums text-stark-dark">TenantScope</p>
                <p class="mt-1 text-sm text-stark-muted">Resolución por subdominio sin fallback y RBAC por sede</p>
            </x-stark-card>

            <x-stark-card>
                <p class="text-xs font-medium text-stark-muted">Trazabilidad normativa</p>
                <p class="mt-2 font-display text-2xl font-bold tabular-nums text-stark-dark">SHA-256 + Auditoría</p>
                <p class="mt-1 text-sm text-stark-muted">HCE inmutable con notas aclaratorias y bitácora sin PHI</p>
            </x-stark-card>

            <x-stark-card>
                <p class="text-xs font-medium text-stark-muted">Plazo radicación MUV</p>
                <p class="mt-2 font-display text-2xl font-bold tabular-nums text-stark-brand">22 días hábiles</p>
                <p class="mt-1 text-sm text-stark-muted">Semáforo operativo con festivos colombianos Ley Emiliani</p>
            </x-stark-card>
        </div>

        <x-stark-card>
            <x-slot:header>
                <div class="flex items-center justify-between">
                    <span class="font-display text-sm font-bold">Accesos directos operativos (Regla de los 3 Clics)</span>
                    <span class="font-mono text-xs text-stark-border tabular-nums">MVP Clínico Operativo</span>
                </div>
            </x-slot:header>

            <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                @if (app(\App\Support\Tenancy\TenantContext::class)->check())
                    @can('viewAny', \App\Models\Appointment::class)
                        <div class="flex flex-col justify-between gap-3 rounded-sm border-2 border-stark-border bg-stark-surface2/50 p-4">
                            <div>
                                <p class="font-display text-base font-bold text-stark-dark">Agenda y recaudo</p>
                                <p class="mt-1 text-xs text-stark-muted">Citas, especialistas visitantes, Gmail OAuth2 y cobro directo a Fluvia.</p>
                            </div>
                            <div>
                                <x-stark-button variant="brand" size="sm" :href="route('agenda.index')" wire:navigate>
                                    Abrir agenda
                                </x-stark-button>
                            </div>
                        </div>
                    @endcan

                    @can('viewAny', \App\Models\ClinicalEncounter::class)
                        <div class="flex flex-col justify-between gap-3 rounded-sm border-2 border-stark-border bg-stark-surface2/50 p-4">
                            <div>
                                <p class="font-display text-base font-bold text-stark-dark">Historia clínica (HCE)</p>
                                <p class="mt-1 text-xs text-stark-muted">Atención en 3 columnas, alertas, firma SHA-256, PDF y QR verificable.</p>
                            </div>
                            <div>
                                <x-stark-button variant="secondary" size="sm" :href="route('hce.index')" wire:navigate>
                                    Ir a HCE
                                </x-stark-button>
                            </div>
                        </div>
                    @endcan

                    @can('viewAny', \App\Models\Patient::class)
                        <div class="flex flex-col justify-between gap-3 rounded-sm border-2 border-stark-border bg-stark-surface2/50 p-4">
                            <div>
                                <p class="font-display text-base font-bold text-stark-dark">Pacientes y cédula QR</p>
                                <p class="mt-1 text-xs text-stark-muted">Registro con lector PDF417/QR, cifrado Ley 1581 y catálogos CIE/CUPS.</p>
                            </div>
                            <div>
                                <x-stark-button variant="white" size="sm" :href="route('patients.index')" wire:navigate>
                                    Ver pacientes
                                </x-stark-button>
                            </div>
                        </div>
                    @endcan

                    @can('viewAny', \App\Models\RipsTransmission::class)
                        <div class="flex flex-col justify-between gap-3 rounded-sm border-2 border-stark-border bg-stark-surface2/50 p-4">
                            <div>
                                <p class="font-display text-base font-bold text-stark-dark">FEV-RIPS, MUV y Fluvia</p>
                                <p class="mt-1 text-xs text-stark-muted">DIAN Salud, validación MUV con CUV, ZIP de radicación y puente ERP.</p>
                            </div>
                            <div>
                                <x-stark-button variant="white" size="sm" :href="route('rips.index')" wire:navigate>
                                    Abrir tablero RIPS
                                </x-stark-button>
                            </div>
                        </div>
                    @endcan

                    @can('viewAny', \App\Models\AuditLog::class)
                        <div class="flex flex-col justify-between gap-3 rounded-sm border-2 border-stark-border bg-stark-surface2/50 p-4">
                            <div>
                                <p class="font-display text-base font-bold text-stark-dark">Auditoría inmutable</p>
                                <p class="mt-1 text-xs text-stark-muted">Consulta cronológica de accesos, firmas y exportaciones clínicas.</p>
                            </div>
                            <div>
                                <x-stark-button variant="white" size="sm" :href="route('audit.index')" wire:navigate>
                                    Ver bitácora
                                </x-stark-button>
                            </div>
                        </div>
                    @endcan
                @endif

                <div class="flex flex-col justify-between gap-3 rounded-sm border-2 border-stark-border bg-stark-surface2/50 p-4">
                    <div>
                        <p class="font-display text-base font-bold text-stark-dark">Seguridad y cuenta</p>
                        <p class="mt-1 text-xs text-stark-muted">Credenciales, verificación en dos pasos (2FA) y llaves de acceso.</p>
                    </div>
                    <div>
                        <x-stark-button variant="white" size="sm" :href="route('profile.edit')" wire:navigate>
                            Configurar cuenta
                        </x-stark-button>
                    </div>
                </div>
            </div>
        </x-stark-card>
    </div>
</x-layouts::app>
