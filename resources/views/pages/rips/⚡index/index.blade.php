<section class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            {{-- unslop-anything-ignore heavy-weight --}}
            <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">Tablero FEV-RIPS y Validación MUV</h1>
            <p class="mt-1 text-sm text-stark-muted">
                Emisión FEV-Salud DIAN, validación conjunta MUV (Res. 948/2026), obtención de CUV y control del plazo de 22 días hábiles
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <x-status-badge variant="info">Plazo legal: 22 días hábiles</x-status-badge>
            @can('create', \App\Models\RipsTransmission::class)
                <x-stark-button
                    type="button"
                    variant="brand"
                    wire:click="queuePendingPrevalidated"
                    wire:loading.attr="disabled"
                    data-test="queue-muv-btn"
                >
                    Validar facturas pendientes en MUV
                </x-stark-button>
            @endcan
        </div>
    </div>

    <x-stark-validation-summary />

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-stark-card>
            <p class="text-xs font-semibold text-stark-muted">Validadas con CUV</p>
            <p class="mt-1 font-display text-2xl font-bold tabular-nums text-stark-success">{{ $this->kpis['validated'] }}</p>
            <p class="mt-2 text-xs text-stark-muted">Listas para radicación y paquete ZIP</p>
        </x-stark-card>

        <x-stark-card>
            <p class="text-xs font-semibold text-stark-muted">Rechazadas por MUV</p>
            <p class="mt-1 font-display text-2xl font-bold tabular-nums text-stark-danger">{{ $this->kpis['rejected'] }}</p>
            <p class="mt-2 text-xs text-stark-muted">Con guía de corrección y Nota de Ajuste</p>
        </x-stark-card>

        <x-stark-card>
            <p class="text-xs font-semibold text-stark-muted">En riesgo (&ge; 18 días hábiles)</p>
            <p class="mt-1 font-display text-2xl font-bold tabular-nums text-stark-accent">{{ $this->kpis['at_risk'] }}</p>
            <p class="mt-2 text-xs text-stark-muted">Semáforo naranja/rojo por radicar</p>
        </x-stark-card>

        <x-stark-card>
            <p class="text-xs font-semibold text-stark-muted">FEV-Salud aceptadas DIAN</p>
            <p class="mt-1 font-display text-2xl font-bold tabular-nums text-stark-info">{{ $this->kpis['dian_accepted'] }}</p>
            <p class="mt-2 text-xs text-stark-muted">Facturas electrónicas con CUFE</p>
        </x-stark-card>
    </div>

    @can('create', \App\Models\RipsTransmission::class)
        <x-stark-card>
            <x-slot:header>
                <div class="flex items-center justify-between">
                    <span class="font-display text-sm font-bold">Emitir FEV-Salud DIAN y pre-validar JSON RIPS</span>
                    <x-status-badge variant="alt">Res. 948 / 2026</x-status-badge>
                </div>
            </x-slot:header>

            <form wire:submit="generatePrevalidation" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-stark-select name="encounter_id" wire:model="encounter_id" label="Atención clínica" required>
                    <option value="">Seleccione una atención</option>
                    @foreach ($this->encounters as $encounter)
                        <option value="{{ $encounter->id }}">
                            {{ $encounter->encounter_number }} ({{ $encounter->patient?->full_name_encrypted ?? 'Paciente' }})
                        </option>
                    @endforeach
                </x-stark-select>

                <x-stark-select name="operation_type" wire:model="operation_type" label="Escenario RIPS" required>
                    <option value="fev_rips">FEV + RIPS (Emite XML DIAN)</option>
                    <option value="rips_sin_factura">RIPS sin factura</option>
                    <option value="nota_ajuste">Nota de ajuste (NA)</option>
                </x-stark-select>

                <x-stark-input name="note_number" wire:model="note_number" label="Número de nota (si aplica)" placeholder="Automático" />

                <x-stark-input name="invoice_subtotal" type="number" min="1" step="0.01" wire:model="invoice_subtotal" label="Valor a facturar si falta tarifa (COP)" />

                <x-stark-select name="user_type_code" wire:model="user_type_code" label="Tipo de usuario (opcional)">
                    <option value="">El de la atención</option>
                    @foreach (\App\Support\Rips\RipsReference::options('user_types') as $code => $name)
                        <option value="{{ $code }}">{{ $code }} · {{ $name }}</option>
                    @endforeach
                </x-stark-select>

                <x-stark-input name="siras_registration_number" wire:model="siras_registration_number" label="Registro SIRAS (SOAT)" />

                <div class="flex items-end justify-end">
                    <x-stark-button type="submit" variant="brand" data-test="generate-rips-btn">
                        Generar y pre-validar
                    </x-stark-button>
                </div>
            </form>
        </x-stark-card>
    @endcan

    <x-stark-card contentClass="p-0">
        <x-slot:header>
            <span class="font-display text-sm font-bold">Transmisiones FEV-RIPS y semáforo de 22 días hábiles</span>
        </x-slot:header>

        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-sm">
                <thead>
                    <tr class="border-b-2 border-stark-dark bg-stark-surface2 text-stark-text">
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Factura / Escenario</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Pagador (CUCON)</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Semáforo 22 días</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Estado MUV</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">CUV</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y-2 divide-stark-border">
                    @forelse ($this->transmissions as $transmission)
                        @php
                            $invoice = $transmission->healthInvoice;
                            $semaphore = $this->semaphoreFor($transmission);
                            $contract = $invoice?->payerContract ?? $transmission->encounter?->payerContract;
                        @endphp
                        <tr wire:key="rips-{{ $transmission->id }}" class="bg-stark-surface hover:bg-stark-surface2/60">
                            <td class="px-4 py-3 align-top">
                                <p class="font-mono text-xs font-bold tabular-nums text-stark-dark">
                                    {{ $invoice?->invoice_number ?? ($transmission->note_number ?? $transmission->encounter?->encounter_number ?? 'SIN-FEV') }}
                                </p>
                                <p class="mt-0.5 text-xs text-stark-muted">{{ $transmission->operation_type->label() }}</p>
                                @if ($invoice?->cufe)
                                    <p class="mt-0.5 font-mono text-xs text-stark-muted">CUFE: {{ substr($invoice->cufe, 0, 12) }}…</p>
                                @endif
                            </td>

                            <td class="px-4 py-3 align-top">
                                <p class="text-xs font-semibold text-stark-dark">{{ $contract?->payer_name ?? 'Particular / Sin convenio' }}</p>
                                <p class="mt-0.5 font-mono text-xs tabular-nums text-stark-muted">{{ $contract?->cucon_code ?? 'SIN-CUCON' }}</p>
                            </td>

                            <td class="px-4 py-3 align-top">
                                @if ($transmission->muv_status === \App\Enums\MuvStatus::Validated)
                                    <x-status-badge variant="success">Radicable con CUV</x-status-badge>
                                @elseif ($transmission->muv_status === \App\Enums\MuvStatus::Superseded)
                                    <x-status-badge variant="neutral">No aplica</x-status-badge>
                                @elseif ($semaphore !== null)
                                    <x-status-badge :variant="$semaphore['badge_variant']">{{ $semaphore['label'] }}</x-status-badge>
                                @else
                                    <x-status-badge variant="neutral">Sin fecha base</x-status-badge>
                                @endif
                            </td>

                            <td class="px-4 py-3 align-top">
                                <x-status-badge :variant="$transmission->muv_status->badgeVariant()">
                                    {{ $transmission->muv_status->label() }}
                                </x-status-badge>
                                @if ($transmission->validationErrors->where('is_resolved', false)->isNotEmpty())
                                    <p class="mt-1 text-xs font-medium text-stark-danger">
                                        {{ $transmission->validationErrors->where('is_resolved', false)->count() }} error(es) activos
                                    </p>
                                @endif
                            </td>

                            <td class="px-4 py-3 align-top font-mono text-xs tabular-nums text-stark-dark">
                                <p>{{ $transmission->cuv_code ?? 'Pendiente' }}</p>
                                @if ($invoice)
                                    <p class="mt-1 text-stark-muted">
                                        @if ($invoice->fluvia_document_id)
                                            CxC: {{ $invoice->fluvia_document_id }} ·
                                        @endif
                                        Recaudado COP {{ number_format((float) $invoice->paid_amount, 0, ',', '.') }} / {{ number_format((float) $invoice->total_amount, 0, ',', '.') }}
                                    </p>
                                @endif
                            </td>

                            <td class="px-4 py-3 align-top">
                                <div class="flex flex-wrap items-center gap-2">
                                    @can('update', $transmission)
                                        @if (in_array($transmission->muv_status, [\App\Enums\MuvStatus::Prevalidated, \App\Enums\MuvStatus::Pending], true))
                                            <x-stark-button
                                                type="button"
                                                size="sm"
                                                variant="secondary"
                                                wire:click="submitToMuv({{ $transmission->id }})"
                                                data-test="send-muv-{{ $transmission->id }}"
                                            >
                                                Enviar a MUV
                                            </x-stark-button>
                                        @endif

                                        @if ($transmission->muv_status === \App\Enums\MuvStatus::Rejected)
                                            <x-stark-button
                                                type="button"
                                                size="sm"
                                                variant="warning"
                                                wire:click="inspectTransmissionErrors({{ $transmission->id }})"
                                                data-test="inspect-errors-{{ $transmission->id }}"
                                            >
                                                Ver errores / Nota
                                            </x-stark-button>
                                            <x-stark-button
                                                type="button"
                                                size="sm"
                                                variant="white"
                                                wire:click="requeueTransmission({{ $transmission->id }})"
                                                data-test="requeue-{{ $transmission->id }}"
                                            >
                                                Reprocesar
                                            </x-stark-button>
                                        @endif
                                    @endcan

                                    @if ($transmission->json_storage_path !== null)
                                        <x-stark-button
                                            size="sm"
                                            variant="white"
                                            href="{{ route('rips.package.download', $transmission) }}"
                                            data-test="zip-pkg-{{ $transmission->id }}"
                                        >
                                            Paquete ZIP
                                        </x-stark-button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-sm text-stark-muted">
                                Aún no se han generado paquetes JSON RIPS para esta clínica.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-stark-card>

    <x-stark-card>
        <x-slot:header>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="font-display text-sm font-bold">Puente Dual: App Clínica ↔ Fluvia ERP (BFF Seguro)</span>
                @if ($this->erpConnection && $this->erpConnection->canDispatch())
                    <x-status-badge :variant="$this->erpConnection->cash_shift_open ? 'success' : 'warning'">
                        {{ $this->erpConnection->cash_shift_open ? 'Turno caja abierto' : 'Turno caja cerrado' }}
                    </x-status-badge>
                @else
                    <x-status-badge variant="neutral">ERP sin configurar</x-status-badge>
                @endif
            </div>
        </x-slot:header>

        <div class="flex flex-wrap items-center justify-between gap-4 text-xs">
            <div class="space-y-1 text-stark-muted">
                <p>
                    Tenant ERP: <span class="font-mono font-semibold text-stark-dark">{{ $this->erpConnection?->tenant_host ?? 'No enlazado' }}</span>
                    · Política Cero PHI activa en todos los envíos.
                </p>
                @if ($this->erpConnection?->last_low_stock_alert)
                    <p class="font-semibold text-stark-accent">
                        Alerta de inventario Fluvia: {{ $this->erpConnection->last_low_stock_alert }}
                    </p>
                @endif
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if (auth()->user()?->can(\App\Enums\ClinicPermission::TenantSettingsManage->value))
                    <x-stark-button
                        type="button"
                        variant="secondary"
                        size="sm"
                        wire:click="openErpConnectionForm"
                        data-test="configure-fluvia-btn"
                    >
                        {{ $showErpForm ? 'Cerrar configuración' : 'Configurar conexión Fluvia' }}
                    </x-stark-button>
                @endif

                <x-stark-button
                    type="button"
                    variant="white"
                    size="sm"
                    wire:click="testFluviaConnection"
                    data-test="test-fluvia-btn"
                >
                    Probar conexión API v1 Fluvia
                </x-stark-button>
            </div>
        </div>

        @if ($showErpForm && auth()->user()?->can(\App\Enums\ClinicPermission::TenantSettingsManage->value))
            <form wire:submit="saveErpConnection" class="mt-4 grid gap-3 border-t-2 border-stark-border pt-4 sm:grid-cols-2">
                <x-stark-input name="erp_base_url" wire:model="erp_base_url" label="URL base Fluvia ERP" placeholder="https://fluvia.midominio.co" required />
                <x-stark-input name="erp_tenant_host" wire:model="erp_tenant_host" label="Host del tenant en Fluvia" placeholder="miclinica.fluvia.cloud" required />
                <x-stark-input name="erp_api_token" type="password" wire:model="erp_api_token" label="Token API v1 (cifrado AES-256)" placeholder="{{ $this->erpConnection ? 'Dejar vacío para conservar actual' : 'Token de API Fluvia' }}" />
                <x-stark-input name="erp_webhook_secret" type="password" wire:model="erp_webhook_secret" label="Secreto HMAC de webhooks" placeholder="{{ $this->erpConnection ? 'Dejar vacío para conservar actual' : 'whsec_...' }}" />
                <label class="flex items-center gap-2 text-xs font-medium text-stark-text sm:col-span-2">
                    <input type="checkbox" wire:model="erp_is_active" class="size-4 rounded-xs border-2 border-stark-dark text-stark-brand focus-visible:ring-2 focus-visible:ring-stark-dark" />
                    Conexión activa para envíos BFF y webhooks entrantes
                </label>
                <div class="flex justify-end gap-2 sm:col-span-2">
                    <x-stark-button type="button" variant="white" size="sm" wire:click="$set('showErpForm', false)">
                        Cancelar
                    </x-stark-button>
                    <x-stark-button type="submit" variant="brand" size="sm" data-test="save-fluvia-connection-btn">
                        Guardar conexión ERP
                    </x-stark-button>
                </div>
            </form>
        @endif
    </x-stark-card>

    <x-stark-card contentClass="p-0">
        <x-slot:header>
            <span class="font-display text-sm font-bold">Bitácora de sincronización Fluvia ERP (Cero PHI)</span>
        </x-slot:header>

        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-sm">
                <thead>
                    <tr class="border-b-2 border-stark-dark bg-stark-surface2 text-stark-text">
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Endpoint / Evento</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Dirección</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Estado</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Referencia externa</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider text-right">Acción</th>
                    </tr>
                </thead>
                <tbody class="divide-y-2 divide-stark-border">
                    @forelse ($this->erpLogs as $log)
                        <tr wire:key="erp-{{ $log->id }}" class="bg-stark-surface">
                            <td class="px-4 py-2 font-mono text-xs text-stark-dark">{{ $log->endpoint }}</td>
                            <td class="px-4 py-2 text-xs text-stark-muted">{{ $log->direction->value }}</td>
                            <td class="px-4 py-2 text-xs font-semibold text-stark-dark">{{ $log->status->label() }}</td>
                            <td class="px-4 py-2 font-mono text-xs text-stark-muted">{{ $log->fluvia_external_id ?? $log->idempotency_key }}</td>
                            <td class="px-4 py-2 text-right">
                                @if ($log->status === \App\Enums\ErpSyncStatus::Failed && $log->entity_id !== null)
                                    @can('create', \App\Models\RipsTransmission::class)
                                        <x-stark-button
                                            type="button"
                                            size="sm"
                                            variant="warning"
                                            wire:click="retryErpSync({{ $log->id }})"
                                            data-test="retry-erp-{{ $log->id }}"
                                        >
                                            Reintentar
                                        </x-stark-button>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-6 text-center text-sm text-stark-muted">
                                Sin eventos de sincronización con Fluvia ERP todavía.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-stark-card>

    <x-stark-modal name="muv-error-modal" title="Detalle de rechazo MUV y Nota de Ajuste" maxWidth="xl">
        @if ($this->selectedTransmission !== null)
            @php
                $selected = $this->selectedTransmission;
                $activeErrors = $selected->validationErrors->where('is_resolved', false);
            @endphp
            <div class="space-y-4">
                <div class="rounded-sm border-2 border-stark-dark bg-stark-surface2 p-3 text-xs">
                    <p class="font-semibold text-stark-dark">
                        Transmisión:
                        <span class="font-mono">{{ $selected->healthInvoice?->invoice_number ?? $selected->encounter?->encounter_number }}</span>
                        · Escenario: {{ $selected->operation_type->label() }}
                    </p>
                    <p class="mt-1 text-stark-muted">
                        Para errores clínicos o de codificación, la Nota de Ajuste RIPS (tipo <span class="font-mono font-bold">NA</span>) corrige el JSON y reenvía al MUV sin anular la factura electrónica DIAN.
                    </p>
                </div>

                <div class="space-y-2">
                    @forelse ($activeErrors as $err)
                        <div class="rounded-sm border-2 border-stark-danger bg-stark-danger-bg/60 p-3 text-xs">
                            <p class="font-bold text-stark-danger">
                                <span class="font-mono">{{ $err->rule_code }}</span> · {{ $err->muv_message }}
                            </p>
                            <p class="mt-1 text-stark-text">
                                <span class="font-semibold">Cómo corregirlo:</span> {{ $err->friendly_hint }}
                            </p>
                            <p class="mt-1 font-mono text-xs text-stark-muted">Campo: {{ $err->field_path }}</p>
                        </div>
                    @empty
                        <p class="text-xs text-stark-muted">No hay errores activos pendientes para esta transmisión.</p>
                    @endforelse
                </div>

                @can('update', $selected)
                    <div class="space-y-3 rounded-sm border-2 border-stark-border bg-stark-surface2/70 p-3">
                        <p class="font-display text-xs font-bold text-stark-dark">
                            Correcciones para Nota de Ajuste (sin alterar la HCE cerrada ni la factura DIAN)
                        </p>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <x-stark-input name="rsCie11Code" wire:model="rsCie11Code" label="Código CIE-11 (opcional)" placeholder="BA00" />
                            <x-stark-input name="rsCie11Name" wire:model="rsCie11Name" label="Nombre CIE-11 (opcional)" placeholder="Hipertensión esencial" />
                            <x-stark-input name="rsCupsCode" wire:model="rsCupsCode" label="Código CUPS principal (opcional)" placeholder="890201" />
                            <x-stark-input name="rsSiras" wire:model="rsSiras" label="Registro SIRAS (opcional)" placeholder="SIRAS-2026-0001" />
                            <x-stark-input name="rsAuthorization" wire:model="rsAuthorization" label="Número de autorización (opcional)" placeholder="AUT-2026-88412" />
                        </div>
                    </div>
                @endcan

                <div class="flex flex-wrap justify-end gap-2 border-t-2 border-stark-border pt-3">
                    <x-stark-button
                        type="button"
                        variant="white"
                        x-on:click="$dispatch('close-stark-modal', 'muv-error-modal')"
                    >
                        Cerrar
                    </x-stark-button>
                    @can('update', $selected)
                        <x-stark-button
                            type="button"
                            variant="brand"
                            wire:click="issueAdjustmentNote"
                            data-test="issue-rs-note-btn"
                        >
                            Emitir Nota de Ajuste (NA) y reenviar
                        </x-stark-button>
                    @endcan
                </div>
            </div>
        @endif
    </x-stark-modal>
</section>
