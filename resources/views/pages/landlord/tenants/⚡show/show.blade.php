@php
    $sub = $this->subscription;
    $quotas = $this->quotas;
    $op = $this->operational;
@endphp

<section class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            <p class="text-xs text-stark-muted">
                <a href="{{ route('landlord.tenants.index') }}" wire:navigate class="underline hover:text-stark-dark">Clientes</a>
                / {{ $tenant->name }}
            </p>
            <div class="mt-1 flex flex-wrap items-center gap-2">
                {{-- unslop-anything-ignore heavy-weight --}}
                <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">
                    {{ $tenant->name }}
                </h1>
                <x-status-badge :variant="$tenant->status->badgeVariant()">
                    {{ $tenant->status->label() }}
                </x-status-badge>
            </div>
            <p class="mt-1 font-mono text-xs tabular-nums text-stark-muted">
                {{ $tenant->portalUrl() }} · NIT {{ $tenant->nit }} · REPS {{ $tenant->reps_code ?? 'Pendiente' }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @can('update', $tenant)
                <x-stark-button :href="route('landlord.tenants.edit', ['tenant' => $tenant])" wire:navigate variant="white" size="sm">
                    Editar datos
                </x-stark-button>
            @endcan
            @if ($tenant->status->allowsAccess())
                <x-stark-button :href="$tenant->portalUrl()" target="_blank" rel="noopener" variant="dark" size="sm">
                    Abrir portal
                </x-stark-button>
            @endif
        </div>
    </div>

    <x-stark-validation-summary />

    @if ($oneTimePasswordValue !== null)
        <div role="alert" class="rounded-[6px] border-[2.5px] border-stark-dark bg-stark-warning-bg p-4 shadow-brutal-sm" data-test="onetime-password-banner">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="space-y-1">
                    <p class="font-display text-sm font-bold text-stark-dark">
                        Contraseña temporal generada (se muestra una única vez)
                    </p>
                    <p class="text-xs text-stark-text">
                        Usuario: <span class="font-mono font-bold">{{ $oneTimePasswordEmail }}</span>
                    </p>
                    <p class="rounded-xs border-2 border-stark-dark bg-stark-surface px-3 py-1.5 font-mono text-sm font-bold text-stark-dark select-all">
                        {{ $oneTimePasswordValue }}
                    </p>
                </div>
                <x-stark-button type="button" variant="white" size="sm" wire:click="dismissOneTimePassword">
                    Ya la copié
                </x-stark-button>
            </div>
        </div>
    @endif

    <div class="flex flex-wrap gap-2 border-b-2 border-stark-border pb-3">
        @foreach (['resumen' => 'Resumen y cuotas', 'plan' => 'Plan y suscripción', 'admins' => 'Administradores IPS', 'auditoria' => 'Auditoría Landlord'] as $tabKey => $tabLabel)
            <x-stark-button
                type="button"
                size="sm"
                :variant="$activeTab === $tabKey ? 'brand' : 'white'"
                wire:click="$set('activeTab', '{{ $tabKey }}')"
                data-test="tab-{{ $tabKey }}"
            >
                {{ $tabLabel }}
            </x-stark-button>
        @endforeach
    </div>

    @if ($activeTab === 'resumen')
        <div class="grid gap-6 lg:grid-cols-12">
            <div class="space-y-6 lg:col-span-7">
                <x-stark-card>
                    <x-slot:header>
                        <span class="font-display text-sm font-bold">Ficha institucional y normativa</span>
                    </x-slot:header>

                    <dl class="grid gap-4 text-xs sm:grid-cols-3">
                        <div>
                            <dt class="text-stark-muted">NIT</dt>
                            <dd class="mt-0.5 font-mono font-bold tabular-nums text-stark-dark">{{ $tenant->nit }}</dd>
                        </div>
                        <div>
                            <dt class="text-stark-muted">Código REPS</dt>
                            <dd class="mt-0.5 font-mono font-bold tabular-nums text-stark-dark">{{ $tenant->reps_code ?? 'Sin asignar' }}</dd>
                        </div>
                        <div>
                            <dt class="text-stark-muted">Zona horaria</dt>
                            <dd class="mt-0.5 font-mono text-stark-dark">{{ $tenant->timezone }}</dd>
                        </div>
                        <div>
                            <dt class="text-stark-muted">Ciudad</dt>
                            <dd class="mt-0.5 font-medium text-stark-dark">{{ $tenant->city ?? 'No especificada' }}</dd>
                        </div>
                        <div>
                            <dt class="text-stark-muted">Contacto principal</dt>
                            <dd class="mt-0.5 text-stark-dark">{{ $tenant->contact_name ?? 'Sin definir' }}</dd>
                        </div>
                        <div>
                            <dt class="text-stark-muted">Correo facturación Fluvia</dt>
                            <dd class="mt-0.5 font-mono text-stark-dark">{{ $tenant->billing_email ?? $tenant->contact_email ?? 'Sin definir' }}</dd>
                        </div>
                    </dl>

                    @if (filled($tenant->internal_notes))
                        <div class="mt-4 rounded-sm border-2 border-stark-border bg-stark-surface2 p-3 text-xs">
                            <p class="font-display font-bold text-stark-dark">Notas internas (solo Landlord)</p>
                            <p class="mt-1 text-stark-text">{{ $tenant->internal_notes }}</p>
                        </div>
                    @endif
                </x-stark-card>

                <x-stark-card>
                    <x-slot:header>
                        <span class="font-display text-sm font-bold">Uso de cupos y métricas agregadas (Cero PHI)</span>
                    </x-slot:header>

                    <div class="space-y-4">
                        @foreach ([
                            'users' => 'Usuarios activos',
                            'professionals' => 'Profesionales médicos',
                            'consulting_rooms' => 'Consultorios activos',
                        ] as $quotaKey => $quotaLabel)
                            @php
                                $q = $quotas[$quotaKey];
                                $pct = $q['limit'] !== null && $q['limit'] > 0 ? min(100, (int) round(($q['used'] / $q['limit']) * 100)) : 20;
                                $widthClass = match (true) {
                                    $pct >= 100 => 'w-full',
                                    $pct >= 85 => 'w-11/12',
                                    $pct >= 75 => 'w-3/4',
                                    $pct >= 60 => 'w-2/3',
                                    $pct >= 45 => 'w-1/2',
                                    $pct >= 30 => 'w-1/3',
                                    $pct >= 15 => 'w-1/5',
                                    $pct > 0 => 'w-1/12',
                                    default => 'w-0',
                                };
                            @endphp
                            <div class="space-y-1">
                                <div class="flex items-center justify-between text-xs">
                                    <span class="font-medium text-stark-text">{{ $quotaLabel }}</span>
                                    <span class="font-mono font-bold tabular-nums text-stark-dark">
                                        {{ $q['used'] }} / {{ $q['limit'] ?? 'Ilimitado' }}
                                    </span>
                                </div>
                                <div class="h-3 w-full overflow-hidden rounded-xs border-2 border-stark-dark bg-stark-surface2">
                                    <div class="h-full {{ $widthClass }} {{ $q['exceeded'] ? 'bg-stark-danger' : 'bg-stark-brand' }}"></div>
                                </div>
                            </div>
                        @endforeach

                        <div class="grid gap-3 pt-2 sm:grid-cols-3">
                            <div class="rounded-sm border-2 border-stark-border bg-stark-surface2 p-3 text-xs">
                                <p class="text-stark-muted">Atenciones este mes</p>
                                <p class="mt-0.5 font-mono text-lg font-bold tabular-nums text-stark-dark">{{ $op['monthly_encounters'] }}</p>
                            </div>
                            <div class="rounded-sm border-2 border-stark-border bg-stark-surface2 p-3 text-xs">
                                <p class="text-stark-muted">RIPS sin CUV</p>
                                <p class="mt-0.5 font-mono text-lg font-bold tabular-nums text-stark-dark">{{ $op['pending_rips_without_cuv'] }}</p>
                            </div>
                            <div class="rounded-sm border-2 border-stark-border bg-stark-surface2 p-3 text-xs">
                                <p class="text-stark-muted">Contratos CUCON</p>
                                <p class="mt-0.5 font-mono text-lg font-bold tabular-nums text-stark-dark">{{ $op['active_contracts'] }}</p>
                            </div>
                        </div>
                    </div>
                </x-stark-card>
            </div>

            <div class="space-y-6 lg:col-span-5">
                <x-stark-card>
                    <x-slot:header>
                        <span class="font-display text-sm font-bold">Salud operativa e integraciones</span>
                    </x-slot:header>

                    <div class="space-y-2.5 text-xs">
                        <div class="flex items-center justify-between border-b border-stark-border pb-2">
                            <span class="text-stark-text">Fluvia ERP clínico</span>
                            <x-status-badge :variant="$op['fluvia_connected'] ? 'success' : 'neutral'">
                                {{ $op['fluvia_connected'] ? 'Conectado' : 'No configurado' }}
                            </x-status-badge>
                        </div>
                        <div class="flex items-center justify-between border-b border-stark-border pb-2">
                            <span class="text-stark-text">Fallos Fluvia (24h)</span>
                            <span class="font-mono font-bold tabular-nums text-stark-dark">{{ $op['fluvia_failed_24h'] }}</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-stark-text">Google Calendar vinculados</span>
                            <span class="font-mono font-bold tabular-nums text-stark-dark">{{ $op['connected_google_calendars'] }} médicos</span>
                        </div>
                    </div>
                </x-stark-card>

                <x-stark-card>
                    <x-slot:header>
                        <span class="font-display text-sm font-bold text-stark-danger">Control de ciclo de vida</span>
                    </x-slot:header>

                    <div class="space-y-4 text-xs">
                        @if ($tenant->suspension_reason)
                            <div class="rounded-sm border-2 border-stark-danger bg-stark-danger-bg px-3 py-2 text-stark-danger">
                                <p class="font-display font-bold">Motivo registrado:</p>
                                <p class="mt-0.5">{{ $tenant->suspension_reason }}</p>
                            </div>
                        @endif

                        @can('transitionStatus', $tenant)
                            <div class="space-y-3">
                                <x-stark-input
                                    name="statusReason"
                                    wire:model="statusReason"
                                    label="Motivo para suspender o archivar"
                                    placeholder="Indique motivo operativo o contractual"
                                />

                                <div class="flex flex-wrap gap-2">
                                    @if ($tenant->status->allowsAccess())
                                        <x-stark-button type="button" variant="danger" size="sm" wire:click="suspendTenant" data-test="btn-suspend-tenant">
                                            Suspender clínica
                                        </x-stark-button>
                                    @else
                                        <x-stark-button type="button" variant="secondary" size="sm" wire:click="reactivateTenant" data-test="btn-reactivate-tenant">
                                            Reactivar clínica
                                        </x-stark-button>
                                    @endif

                                    @can('archive', $tenant)
                                        @if ($tenant->status !== \App\Enums\TenantStatus::Archived)
                                            <x-stark-button type="button" variant="white" size="sm" wire:click="archiveTenant" data-test="btn-archive-tenant">
                                                Archivar (custodia 15 años)
                                            </x-stark-button>
                                        @endif
                                    @endcan
                                </div>
                            </div>
                        @endcan

                        @can('deleteEmpty', $tenant)
                            <div class="border-t-2 border-stark-border pt-3">
                                @if ($op['has_clinical_records'])
                                    <p class="text-stark-muted">
                                        Eliminación definitiva bloqueada: esta clínica ya posee registros clínicos o auditoría clínica (Res. 1995/1999). Use <strong>Archivar</strong>.
                                    </p>
                                @else
                                    <p class="font-display font-bold text-stark-danger">Eliminar clínica vacía (sin registros clínicos)</p>
                                    <div class="mt-2 flex flex-wrap items-end gap-2">
                                        <div class="flex-1">
                                            <x-stark-input
                                                name="confirmDeleteSubdomain"
                                                wire:model="confirmDeleteSubdomain"
                                                label="Escriba el subdominio exacto ({{ $tenant->subdomain }})"
                                                :placeholder="$tenant->subdomain"
                                            />
                                        </div>
                                        <x-stark-button type="button" variant="danger" size="sm" wire:click="deleteEmptyTenant" data-test="btn-delete-empty-tenant">
                                            Eliminar definitivamente
                                        </x-stark-button>
                                    </div>
                                @endif
                            </div>
                        @endcan
                    </div>
                </x-stark-card>
            </div>
        </div>
    @elseif ($activeTab === 'plan')
        <div class="space-y-6">
            <x-stark-card>
                <x-slot:header>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-display text-sm font-bold">Suscripción activa y plan asignado</span>
                        @can('update', $tenant)
                            <div class="flex flex-wrap gap-2">
                                @if ($sub)
                                    <x-stark-button type="button" variant="white" size="sm" wire:click="emitInvoiceNow" data-test="emit-saas-invoice-now">
                                        Emitir factura en Fluvia
                                    </x-stark-button>
                                @endif
                                <x-stark-button type="button" variant="brand" size="sm" wire:click="$toggle('showPlanForm')" data-test="toggle-plan-form">
                                    {{ $showPlanForm ? 'Cerrar editor' : 'Cambiar plan / cupos' }}
                                </x-stark-button>
                            </div>
                        @endcan
                    </div>
                </x-slot:header>

                @if ($sub)
                    <dl class="grid gap-4 text-xs sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <dt class="text-stark-muted">Plan actual</dt>
                            <dd class="mt-0.5 font-display text-sm font-bold text-stark-dark">{{ $sub->plan?->name }}</dd>
                        </div>
                        <div>
                            <dt class="text-stark-muted">Precio pactado (snapshot)</dt>
                            <dd class="mt-0.5 font-mono text-sm font-bold tabular-nums text-stark-dark">
                                $ {{ number_format((float) $sub->price_agreed_cop, 0, ',', '.') }} COP ({{ $sub->billing_cycle->label() }})
                            </dd>
                        </div>
                        <div>
                            <dt class="text-stark-muted">Estado suscripción</dt>
                            <dd class="mt-1">
                                <x-status-badge :variant="$sub->status->badgeVariant()">{{ $sub->status->label() }}</x-status-badge>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-stark-muted">Modalidad</dt>
                            <dd class="mt-1">
                                <x-status-badge :variant="$sub->billing_mode->badgeVariant()">{{ $sub->billing_mode->label() }}</x-status-badge>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-stark-muted">Próximo corte / facturación</dt>
                            <dd class="mt-0.5 font-mono text-stark-dark">{{ $sub->next_billing_at?->setTimezone('America/Bogota')->format('Y-m-d') ?? 'Sin cobro programado' }}</dd>
                        </div>
                        <div>
                            <dt class="text-stark-muted">Días de gracia efectivos</dt>
                            <dd class="mt-0.5 font-mono font-bold text-stark-dark">{{ $sub->effectiveGraceDays() }} días</dd>
                        </div>
                        <div>
                            <dt class="text-stark-muted">Auto-suspensión mora</dt>
                            <dd class="mt-0.5 font-medium text-stark-dark">{{ $sub->auto_suspend ? 'Activada' : 'Desactivada' }}</dd>
                        </div>
                        <div>
                            <dt class="text-stark-muted">Cambio programado al corte</dt>
                            <dd class="mt-0.5 font-medium text-stark-dark">{{ $sub->pendingPlan?->name ?? 'Ninguno' }}</dd>
                        </div>
                    </dl>
                @else
                    <p class="text-sm text-stark-muted">Esta clínica aún no tiene una suscripción SaaS asignada.</p>
                @endif

                <div class="mt-5 border-t-2 border-stark-border pt-4">
                    <p class="font-display text-xs font-bold text-stark-dark">Módulos efectivos habilitados en esta clínica</p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach (\App\Models\SaasPlan::availableFeatures() as $featureKey => $featureLabel)
                            @php $enabled = (bool) ($this->effectiveFeatures[$featureKey] ?? false); @endphp
                            <x-status-badge :variant="$enabled ? 'success' : 'neutral'">
                                {{ $enabled ? '✓' : '×' }} {{ $featureLabel }}
                            </x-status-badge>
                        @endforeach
                    </div>
                </div>
            </x-stark-card>

            @if ($showPlanForm)
                <x-stark-card>
                    <x-slot:header>
                        <span class="font-display text-sm font-bold">Asignar o cambiar plan SaaS y overrides de cupos</span>
                    </x-slot:header>

                    <form wire:submit="saveSubscription" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <x-stark-select name="plan_id" wire:model="plan_id" label="Plan SaaS" required>
                            @foreach ($this->activePlans as $planOption)
                                <option value="{{ $planOption->id }}">{{ $planOption->name }}</option>
                            @endforeach
                        </x-stark-select>

                        <x-stark-select name="plan_cycle" wire:model="plan_cycle" label="Ciclo" required>
                            @foreach (\App\Enums\BillingCycle::cases() as $cycle)
                                <option value="{{ $cycle->value }}">{{ $cycle->label() }}</option>
                            @endforeach
                        </x-stark-select>

                        <x-stark-select name="plan_mode" wire:model="plan_mode" label="Modalidad" required>
                            @foreach (\App\Enums\BillingMode::cases() as $mode)
                                <option value="{{ $mode->value }}">{{ $mode->label() }}</option>
                            @endforeach
                        </x-stark-select>

                        <x-stark-select name="plan_timing" wire:model="plan_timing" label="Cuándo aplicar el cambio" required>
                            <option value="immediate">Inmediato (upgrade / ajuste actual)</option>
                            <option value="next_cycle">Al próximo corte (downgrade programado)</option>
                        </x-stark-select>

                        <x-stark-input name="plan_price_agreed" type="number" min="0" step="1000" wire:model="plan_price_agreed" label="Precio pactado (COP)" />
                        <x-stark-input name="plan_grace_override" type="number" min="0" wire:model="plan_grace_override" label="Override días de gracia" />

                        <x-stark-input name="override_max_users" type="number" min="1" wire:model="override_max_users" label="Override máx. usuarios" placeholder="Vacío = usar plan" />
                        <x-stark-input name="override_max_professionals" type="number" min="1" wire:model="override_max_professionals" label="Override máx. médicos" placeholder="Vacío = usar plan" />
                        <x-stark-input name="override_max_consulting_rooms" type="number" min="1" wire:model="override_max_consulting_rooms" label="Override máx. consultorios" placeholder="Vacío = usar plan" />

                        <label for="plan_auto_suspend_chk" class="flex items-center gap-2 text-xs font-medium text-stark-text sm:col-span-2">
                            <input id="plan_auto_suspend_chk" type="checkbox" wire:model="plan_auto_suspend" class="size-4 accent-stark-brand" />
                            Suspender automáticamente al vencerse los días de gracia
                        </label>

                        <div class="flex justify-end gap-2 sm:col-span-2 lg:col-span-3">
                            <x-stark-button type="button" variant="white" size="sm" wire:click="$set('showPlanForm', false)">
                                Cancelar
                            </x-stark-button>
                            <x-stark-button type="submit" variant="brand" size="sm" data-test="submit-save-subscription">
                                Guardar suscripción
                            </x-stark-button>
                        </div>
                    </form>
                </x-stark-card>
            @endif

            <x-stark-card contentClass="p-0">
                <x-slot:header>
                    <span class="font-display text-sm font-bold">Historial de facturas SaaS (Fluvia ERP)</span>
                </x-slot:header>

                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-sm">
                        <thead>
                            <tr class="border-b-2 border-stark-dark bg-stark-surface2 text-stark-text">
                                <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Factura</th>
                                <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Período / Vence</th>
                                <th class="px-4 py-2.5 text-right font-display text-xs font-bold uppercase tracking-wider">Total (COP)</th>
                                <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Estado</th>
                                <th class="px-4 py-2.5 text-right font-display text-xs font-bold uppercase tracking-wider">Acción</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stark-border">
                            @forelse ($this->saasInvoices as $inv)
                                <tr wire:key="tenant-saas-inv-{{ $inv->id }}">
                                    <td class="px-4 py-2.5 font-mono text-xs font-bold text-stark-dark">{{ $inv->invoice_number ?? 'PENDIENTE' }}</td>
                                    <td class="px-4 py-2.5 font-mono text-xs tabular-nums text-stark-muted">
                                        {{ $inv->period_start->toDateString() }} / {{ $inv->period_end->toDateString() }} · Vence {{ $inv->due_date->toDateString() }}
                                    </td>
                                    <td class="px-4 py-2.5 text-right font-mono text-xs font-bold tabular-nums text-stark-dark">
                                        $ {{ number_format((float) $inv->total_cop, 0, ',', '.') }}
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <x-status-badge :variant="$inv->status->badgeVariant()">{{ $inv->status->label() }}</x-status-badge>
                                    </td>
                                    <td class="px-4 py-2.5 text-right">
                                        @can('update', $tenant)
                                            @if (! $inv->status->isSettled())
                                                <x-stark-button type="button" variant="secondary" size="sm" wire:click="confirmInvoicePaid({{ $inv->id }})">
                                                    Confirmar pago
                                                </x-stark-button>
                                            @endif
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-4 py-6 text-center text-xs text-stark-muted">
                                        Sin facturas SaaS emitidas todavía para esta clínica.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-stark-card>
        </div>
    @elseif ($activeTab === 'admins')
        <x-stark-card>
            <x-slot:header>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-display text-sm font-bold">Administradores IPS de esta clínica</span>
                    @can('manageAdmins', $tenant)
                        <x-stark-button type="button" variant="brand" size="sm" wire:click="$toggle('showNewAdminForm')" data-test="toggle-new-admin">
                            <flux:icon.plus class="size-4" />
                            {{ $showNewAdminForm ? 'Cerrar' : 'Agregar Admin IPS' }}
                        </x-stark-button>
                    @endcan
                </div>
            </x-slot:header>

            @if ($showNewAdminForm)
                <form wire:submit="provisionAdmin" class="mb-4 grid gap-3 rounded-sm border-2 border-stark-dark bg-stark-surface2 p-4 sm:grid-cols-3">
                    <x-stark-input name="newAdminName" wire:model="newAdminName" label="Nombre completo" required />
                    <x-stark-input name="newAdminEmail" type="email" wire:model="newAdminEmail" label="Correo corporativo" required />
                    <div class="flex items-end">
                        <x-stark-button type="submit" variant="brand" size="sm" data-test="submit-new-admin">
                            Crear o vincular Admin
                        </x-stark-button>
                    </div>
                </form>
            @endif

            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left text-sm">
                    <thead>
                        <tr class="border-b-2 border-stark-dark bg-stark-surface2 text-stark-text">
                            <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Nombre</th>
                            <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Correo</th>
                            <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Membresía</th>
                            <th class="px-4 py-2.5 text-right font-display text-xs font-bold uppercase tracking-wider">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stark-border">
                        @forelse ($this->clinicAdmins as $adminUser)
                            @php
                                $pivot = $adminUser->getAttribute('pivot');
                                $isMemberActive = $pivot !== null && (bool) ($pivot->is_active ?? false);
                            @endphp
                            <tr wire:key="clinic-admin-{{ $adminUser->id }}">
                                <td class="px-4 py-2.5 font-medium text-stark-dark">{{ $adminUser->name }}</td>
                                <td class="px-4 py-2.5 font-mono text-xs text-stark-muted">{{ $adminUser->email }}</td>
                                <td class="px-4 py-2.5">
                                    <x-status-badge :variant="$isMemberActive ? 'success' : 'danger'">
                                        {{ $isMemberActive ? 'Activo' : 'Desactivado' }}
                                    </x-status-badge>
                                </td>
                                <td class="px-4 py-2.5 text-right">
                                    @can('manageAdmins', $tenant)
                                        <div class="flex flex-wrap justify-end gap-2">
                                            <x-stark-button type="button" variant="white" size="sm" wire:click="resetAdminPassword({{ $adminUser->id }})" data-test="reset-admin-pw-{{ $adminUser->id }}">
                                                Resetear clave
                                            </x-stark-button>
                                            <x-stark-button type="button" :variant="$isMemberActive ? 'danger' : 'secondary'" size="sm" wire:click="toggleAdminMembership({{ $adminUser->id }})">
                                                {{ $isMemberActive ? 'Desactivar' : 'Activar' }}
                                            </x-stark-button>
                                        </div>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-6 text-center text-xs text-stark-muted">
                                    Sin administradores IPS registrados.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-stark-card>
    @elseif ($activeTab === 'auditoria')
        <x-stark-card contentClass="p-0">
            <x-slot:header>
                <span class="font-display text-sm font-bold">Bitácora inmutable Landlord de esta clínica</span>
            </x-slot:header>

            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left text-sm">
                    <thead>
                        <tr class="border-b-2 border-stark-dark bg-stark-surface2 text-stark-text">
                            <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Fecha (COT)</th>
                            <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Operador</th>
                            <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Acción</th>
                            <th class="px-4 py-2.5 font-display text-xs font-bold uppercase tracking-wider">Origen</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stark-border">
                        @forelse ($this->auditLogs as $log)
                            <tr wire:key="tenant-audit-{{ $log->id }}">
                                <td class="px-4 py-2.5 font-mono text-xs tabular-nums text-stark-muted">
                                    {{ $log->occurred_at->setTimezone('America/Bogota')->format('Y-m-d H:i:s') }}
                                </td>
                                <td class="px-4 py-2.5 text-xs font-medium text-stark-dark">{{ $log->actor?->name ?? 'Sistema' }}</td>
                                <td class="px-4 py-2.5 text-xs text-stark-text">{{ $log->action->label() }}</td>
                                <td class="px-4 py-2.5 font-mono text-xs text-stark-muted">{{ $log->source }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-6 text-center text-xs text-stark-muted">
                                    Sin eventos registrados para esta clínica.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-stark-card>
    @endif
</section>
