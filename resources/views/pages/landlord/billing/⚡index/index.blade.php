@php
    $kpis = $this->billingKpis;
    $conn = $this->connection;
    $webhookUrl = route('api.webhooks.fluvia-saas');
@endphp

<section class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            {{-- unslop-anything-ignore heavy-weight --}}
            <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">
                Facturación SaaS y Fluvia Operador
            </h1>
            <p class="mt-1 text-sm text-stark-muted">
                Facturas de suscripción sincronizadas con tu cuenta Fluvia ERP, webhooks HMAC y ciclo automático de gracia y suspensión
            </p>
        </div>

        @can('create', \App\Models\Tenant::class)
            <div class="flex flex-wrap gap-2">
                <x-stark-button type="button" variant="white" size="sm" wire:click="runReconciliation" data-test="run-reconcile-fluvia">
                    Reconciliar Fluvia
                </x-stark-button>
                <x-stark-button type="button" variant="brand" size="sm" wire:click="runBillingCycleNow" data-test="run-billing-cycle">
                    Ejecutar ciclo diario
                </x-stark-button>
            </div>
        @endcan
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface p-4 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-muted">Estado Fluvia SaaS</p>
            <div class="mt-2">
                <x-status-badge :variant="$conn?->canDispatch() ? 'success' : 'warning'">
                    {{ $conn?->canDispatch() ? 'Conectado' : 'Pendiente configurar' }}
                </x-status-badge>
            </div>
            <p class="mt-1 font-mono text-[11px] text-stark-muted">{{ $conn?->tenant_host ?? 'Sin host configurado' }}</p>
        </div>

        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface p-4 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-muted">Recaudado este mes (COP)</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-stark-success">
                $ {{ number_format($kpis['collected_month'], 0, ',', '.') }}
            </p>
        </div>

        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface p-4 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-muted">Emitidas pendientes (COP)</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-stark-dark">
                $ {{ number_format($kpis['pending_total'], 0, ',', '.') }}
            </p>
        </div>

        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface p-4 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-muted">En mora / Fallos sync</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-stark-danger">
                $ {{ number_format($kpis['overdue_total'], 0, ',', '.') }}
            </p>
            <p class="mt-1 text-xs text-stark-muted">{{ $kpis['failed_sync_count'] }} fallo(s) de sincronización</p>
        </div>
    </div>

    <div class="flex flex-wrap gap-2 border-b-2 border-stark-border pb-3">
        @foreach (['invoices' => 'Facturas SaaS', 'logs' => 'Webhooks y logs', 'config' => 'Configuración Fluvia SaaS'] as $tabKey => $tabLabel)
            <x-stark-button
                type="button"
                size="sm"
                :variant="$activeTab === $tabKey ? 'brand' : 'white'"
                wire:click="$set('activeTab', '{{ $tabKey }}')"
                data-test="billing-tab-{{ $tabKey }}"
            >
                {{ $tabLabel }}
            </x-stark-button>
        @endforeach
    </div>

    @if ($activeTab === 'invoices')
        <x-stark-card contentClass="p-4">
            <div class="grid gap-4 sm:grid-cols-3">
                <div class="sm:col-span-2">
                    <x-stark-search
                        name="search"
                        wire:model.live.debounce.200ms="search"
                        placeholder="Buscar por clínica, subdominio o número de factura..."
                        ariaLabel="Buscar facturas SaaS"
                    />
                </div>
                <x-stark-select name="statusFilter" wire:model.live="statusFilter" aria-label="Filtrar estado factura">
                    <option value="all">Estado: Todas</option>
                    @foreach (\App\Enums\SaasInvoiceStatus::cases() as $st)
                        <option value="{{ $st->value }}">{{ $st->label() }}</option>
                    @endforeach
                    <option value="sync_failed">Error de sincronización</option>
                </x-stark-select>
            </div>
        </x-stark-card>

        <x-stark-card contentClass="p-0">
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left text-sm">
                    <thead>
                        <tr class="border-b-2 border-stark-dark bg-stark-surface2 text-stark-text">
                            <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Factura</th>
                            <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Clínica / Plan</th>
                            <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Período / Vence</th>
                            <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider text-right">Total / Pagado</th>
                            <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Estado</th>
                            <th class="px-4 py-3 text-right font-display text-xs font-bold uppercase tracking-wider">Acción</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y-2 divide-stark-border">
                        @forelse ($this->invoices as $invoice)
                            <tr wire:key="saas-inv-{{ $invoice->id }}" class="hover:bg-stark-surface2/60">
                                <td class="px-4 py-3 font-mono text-xs">
                                    <p class="font-bold text-stark-dark">{{ $invoice->invoice_number ?? 'PENDIENTE' }}</p>
                                    <p class="text-[11px] text-stark-muted">Sync: {{ $invoice->sync_status }}</p>
                                </td>
                                <td class="px-4 py-3 text-xs">
                                    <p class="font-display font-bold text-stark-dark">{{ $invoice->tenant?->name ?? 'Clínica' }}</p>
                                    <p class="text-stark-muted">{{ $invoice->plan?->name }}</p>
                                </td>
                                <td class="px-4 py-3 font-mono text-xs tabular-nums text-stark-muted">
                                    <p>{{ $invoice->period_start->toDateString() }} / {{ $invoice->period_end->toDateString() }}</p>
                                    <p class="text-stark-dark">Vence {{ $invoice->due_date->toDateString() }}</p>
                                </td>
                                <td class="px-4 py-3 text-right font-mono text-xs tabular-nums">
                                    <p class="font-bold text-stark-dark">$ {{ number_format((float) $invoice->total_cop, 0, ',', '.') }}</p>
                                    <p class="text-stark-success">Pagado $ {{ number_format((float) $invoice->paid_cop, 0, ',', '.') }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <x-status-badge :variant="$invoice->status->badgeVariant()">
                                        {{ $invoice->status->label() }}
                                    </x-status-badge>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    @can('create', \App\Models\Tenant::class)
                                        <div class="flex flex-wrap justify-end gap-1.5">
                                            @if (! $invoice->status->isSettled())
                                                <x-stark-button
                                                    type="button"
                                                    variant="secondary"
                                                    size="sm"
                                                    wire:click="confirmManualPayment({{ $invoice->id }})"
                                                    data-test="confirm-paid-{{ $invoice->id }}"
                                                >
                                                    Confirmar pago
                                                </x-stark-button>
                                            @endif
                                            @if ($invoice->sync_status === 'failed')
                                                <x-stark-button type="button" variant="white" size="sm" wire:click="retrySync({{ $invoice->id }})">
                                                    Reintentar sync
                                                </x-stark-button>
                                            @endif
                                        </div>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-sm text-stark-muted">
                                    Aún no se han emitido facturas SaaS.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($this->invoices->hasPages())
                <div class="border-t-2 border-stark-border px-4 py-3">
                    {{ $this->invoices->links() }}
                </div>
            @endif
        </x-stark-card>
    @elseif ($activeTab === 'logs')
        <x-stark-card contentClass="p-0">
            <x-slot:header>
                <span class="font-display text-sm font-bold">Últimos eventos de sincronización y webhooks HMAC</span>
            </x-slot:header>

            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left text-sm">
                    <thead>
                        <tr class="border-b-2 border-stark-dark bg-stark-surface2 text-stark-text">
                            <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Fecha</th>
                            <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Dirección</th>
                            <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Endpoint / Evento</th>
                            <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Clínica</th>
                            <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Estado</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stark-border">
                        @forelse ($this->syncLogs as $log)
                            <tr wire:key="sync-log-{{ $log->id }}">
                                <td class="px-4 py-2.5 font-mono text-xs tabular-nums text-stark-muted">
                                    {{ $log->created_at?->setTimezone('America/Bogota')->format('Y-m-d H:i:s') }}
                                </td>
                                <td class="px-4 py-2.5 font-mono text-xs text-stark-dark">{{ $log->direction }}</td>
                                <td class="px-4 py-2.5 font-mono text-xs text-stark-text">{{ $log->endpoint }}</td>
                                <td class="px-4 py-2.5 text-xs text-stark-dark">{{ $log->tenant?->subdomain ?? 'Global' }}</td>
                                <td class="px-4 py-2.5">
                                    <x-status-badge :variant="$log->status === 'synced' ? 'success' : ($log->status === 'failed' ? 'danger' : 'warning')">
                                        {{ $log->status }}
                                    </x-status-badge>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-6 text-center text-xs text-stark-muted">
                                    Sin registros de sincronización todavía.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-stark-card>
    @elseif ($activeTab === 'config')
        <x-stark-card>
            <x-slot:header>
                <span class="font-display text-sm font-bold">Credenciales Fluvia ERP del Operador SaaS (Cifradas)</span>
            </x-slot:header>

            <div class="mb-4 rounded-sm border-2 border-stark-dark bg-stark-surface2 p-3 text-xs">
                <p class="font-display font-bold text-stark-dark">URL de Webhook entrante para configurar en Fluvia:</p>
                <p class="mt-1 font-mono text-stark-brand select-all">{{ $webhookUrl }}</p>
                <p class="mt-1 text-stark-muted">
                    Cabeceras soportadas: <span class="font-mono">X-Fluvia-Timestamp</span> + <span class="font-mono">X-Fluvia-Signature</span> o <span class="font-mono">X-Fluvia-Webhook-Signature</span> (HMAC-SHA256).
                </p>
            </div>

            <form wire:submit="saveConnection" class="grid gap-4 sm:grid-cols-2">
                <x-stark-input name="base_url" wire:model="base_url" label="URL Base de tu Fluvia ERP" placeholder="https://operador.fluvia.cloud" required />
                <x-stark-input name="tenant_host" wire:model="tenant_host" label="X-Tenant-Host de tu cuenta Fluvia" placeholder="operador.fluvia.cloud" required />
                <x-stark-input name="api_token" type="password" wire:model="api_token" label="Token API Sanctum (dejar vacío para conservar)" placeholder="Bearer token generado en Mi perfil" />
                <x-stark-input name="webhook_secret" type="password" wire:model="webhook_secret" label="Secreto HMAC Webhook (dejar vacío para conservar)" placeholder="whsec_..." />
                <x-stark-input name="emit_days_before_cutoff" type="number" min="0" wire:model="emit_days_before_cutoff" label="Emitir factura N días antes del corte" required />
                <x-stark-input name="default_payment_days" type="number" min="1" wire:model="default_payment_days" label="Plazo de pago por defecto (días)" required />

                <label for="billing_conn_active" class="flex items-center gap-2 text-xs font-medium text-stark-text sm:col-span-2">
                    <input id="billing_conn_active" type="checkbox" wire:model="is_active" class="size-4 accent-stark-brand" />
                    Conexión Fluvia SaaS activa para emisión automática y recepción de webhooks
                </label>

                <div class="flex flex-wrap justify-end gap-2 sm:col-span-2">
                    <x-stark-button type="button" variant="white" size="sm" wire:click="testConnection">
                        Probar conexión
                    </x-stark-button>
                    <x-stark-button type="submit" variant="brand" size="sm" data-test="submit-billing-connection">
                        Guardar configuración
                    </x-stark-button>
                </div>
            </form>
        </x-stark-card>
    @endif
</section>
