<section class="mx-auto flex w-full max-w-7xl flex-col gap-6 p-4 lg:p-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-2 border-stark-dark pb-4">
        <div>
            <h1 class="font-display text-2xl font-bold tracking-tight text-stark-dark">
                Bandeja de soporte Landlord
            </h1>
            <p class="mt-1 text-sm text-stark-muted">
                Cola priorizada por SLA restante, con notas internas aisladas y diagnóstico técnico agregado estrictamente sin PHI.
            </p>
        </div>

        @can('create', \App\Models\Tenant::class)
            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    wire:click="runProactiveCheck"
                    class="rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3.5 py-2 text-xs font-semibold text-stark-dark shadow-brutal-sm"
                >
                    Detectar tickets proactivos
                </button>
                <a
                    href="{{ route('landlord.incidents.index') }}"
                    wire:navigate
                    class="rounded-[6px] border-2 border-stark-dark bg-stark-dark px-3.5 py-2 text-xs font-semibold text-stark-surface shadow-brutal-sm"
                >
                    Declarar incidente
                </a>
            </div>
        @endcan
    </div>

    @if ($this->duplicateClusters !== [])
        <div class="flex flex-col gap-2">
            @foreach ($this->duplicateClusters as $cluster)
                <div wire:key="dup-cluster-{{ $cluster['category'] }}" class="flex flex-wrap items-center justify-between gap-3 rounded-[6px] border-2 border-stark-dark bg-stark-warning/20 px-4 py-2.5 text-xs">
                    <p class="font-display font-bold text-stark-dark">
                        Posible incidente masivo en {{ $cluster['category_label'] }}: {{ $cluster['ticket_count'] }} tickets abiertos de {{ $cluster['tenant_count'] }} clínicas en las últimas 2 horas.
                    </p>
                    <a
                        href="{{ route('landlord.incidents.index', ['module' => $cluster['category']]) }}"
                        wire:navigate
                        class="rounded-xs border-2 border-stark-dark bg-stark-dark px-2.5 py-1 font-semibold text-stark-surface"
                    >
                        Crear incidente global
                    </a>
                </div>
            @endforeach
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
        <div class="rounded-[8px] border-2 border-stark-dark bg-stark-surface p-4 shadow-brutal-sm">
            <p class="text-xs font-semibold text-stark-muted">Tickets abiertos</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-stark-dark">{{ $this->kpis['open_count'] }}</p>
        </div>
        <div class="rounded-[8px] border-2 border-stark-dark bg-stark-surface p-4 shadow-brutal-sm">
            <p class="text-xs font-semibold text-stark-muted">SLA vencido</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums {{ $this->kpis['sla_breached'] > 0 ? 'text-stark-danger' : 'text-stark-dark' }}">
                {{ $this->kpis['sla_breached'] }}
            </p>
        </div>
        <div class="rounded-[8px] border-2 border-stark-dark bg-stark-surface p-4 shadow-brutal-sm">
            <p class="text-xs font-semibold text-stark-muted">1ª respuesta promedio (30 d)</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-stark-dark">
                {{ $this->kpis['avg_first_response_minutes'] !== null ? $this->kpis['avg_first_response_minutes'].' min' : '—' }}
            </p>
        </div>
        <div class="rounded-[8px] border-2 border-stark-dark bg-stark-surface p-4 shadow-brutal-sm">
            <p class="text-xs font-semibold text-stark-muted">CSAT últimos 30 días</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-stark-dark">
                {{ $this->kpis['csat_avg'] !== null ? number_format($this->kpis['csat_avg'], 1).' / 5.0' : '—' }}
            </p>
        </div>
        <div class="rounded-[8px] border-2 border-stark-dark bg-stark-surface p-4 shadow-brutal-sm">
            <p class="text-xs font-semibold text-stark-muted">NPS trimestre actual</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-stark-dark">
                {{ $this->kpis['nps_score'] !== null ? $this->kpis['nps_score'] : '—' }}
            </p>
        </div>
    </div>

    <div class="flex flex-wrap gap-2">
        <input
            type="search"
            aria-label="Buscar ticket, clínica o X-Request-Id"
            wire:model.live.debounce.300ms="search"
            placeholder="Buscar ticket, clínica o X-Request-Id"
            class="min-w-[220px] flex-1 rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 text-sm text-stark-text"
        />
        <select wire:model.live="statusFilter" class="rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 text-sm text-stark-text">
            <option value="">Todos los estados</option>
            @foreach (\App\Enums\SupportTicketStatus::cases() as $st)
                <option value="{{ $st->value }}">{{ $st->label() }}</option>
            @endforeach
        </select>
        <select wire:model.live="priorityFilter" class="rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 text-sm text-stark-text">
            <option value="">Todas las prioridades</option>
            @foreach (\App\Enums\SupportTicketPriority::cases() as $prio)
                <option value="{{ $prio->value }}">{{ $prio->label() }}</option>
            @endforeach
        </select>
        <select wire:model.live="categoryFilter" class="rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 text-sm text-stark-text">
            <option value="">Todas las categorías</option>
            @foreach (\App\Enums\SupportTicketCategory::cases() as $cat)
                <option value="{{ $cat->value }}">{{ $cat->label() }}</option>
            @endforeach
        </select>
    </div>

    <div class="grid gap-6 lg:grid-cols-12">
        <div class="flex flex-col gap-2.5 lg:col-span-5">
            @forelse ($this->tickets as $item)
                <button
                    type="button"
                    wire:key="landlord-ticket-{{ $item->id }}"
                    wire:click="selectTicket({{ $item->id }})"
                    class="w-full rounded-[6px] border-2 p-3.5 text-left transition {{ $selectedTicketId === $item->id ? 'border-stark-dark bg-stark-surface2 shadow-brutal-sm' : 'border-stark-border bg-stark-surface hover:border-stark-dark' }}"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-mono text-xs font-bold text-stark-dark">{{ $item->ticket_number }}</span>
                        <div class="flex items-center gap-1.5">
                            @if ($item->isSlaBreached())
                                <span class="rounded-xs border border-stark-dark bg-stark-danger/15 px-2 py-0.5 font-mono text-[11px] font-bold text-stark-danger">
                                    SLA vencido
                                </span>
                            @endif
                            <span class="rounded-xs border border-stark-dark bg-stark-surface px-2 py-0.5 text-[11px] font-semibold text-stark-dark">
                                {{ $item->priority->label() }}
                            </span>
                            <span class="rounded-xs border border-stark-dark bg-stark-bg px-2 py-0.5 text-[11px] font-semibold text-stark-text">
                                {{ $item->status->label() }}
                            </span>
                        </div>
                    </div>
                    <p class="mt-1.5 font-display text-sm font-bold text-stark-dark">{{ $item->subject }}</p>
                    <p class="mt-1 text-xs text-stark-muted">
                        {{ $item->tenant?->name }} ({{ $item->tenant?->subdomain }}) · {{ $item->category->label() }}
                    </p>
                </button>
            @empty
                <div class="rounded-[6px] border-2 border-dashed border-stark-border bg-stark-surface p-6 text-center text-sm text-stark-muted">
                    No hay tickets que coincidan con los filtros seleccionados.
                </div>
            @endforelse

            <div>
                {{ $this->tickets->links() }}
            </div>
        </div>

        <div class="flex flex-col gap-5 lg:col-span-7">
            @if ($this->selectedTicket)
                @php($ticket = $this->selectedTicket)
                @php($diag = $this->diagnostics)

                <div class="rounded-[8px] border-[2.5px] border-stark-dark bg-stark-surface p-5 shadow-brutal">
                    <div class="flex flex-wrap items-start justify-between gap-3 border-b-2 border-stark-border pb-3">
                        <div>
                            <span class="font-mono text-xs font-bold text-stark-dark">{{ $ticket->ticket_number }}</span>
                            <h2 class="mt-1 font-display text-lg font-bold text-stark-dark">{{ $ticket->subject }}</h2>
                            <p class="mt-0.5 text-xs text-stark-muted">
                                Clínica: <strong>{{ $ticket->tenant?->name }}</strong> · Solicitante: {{ $ticket->requester?->name }}
                            </p>
                        </div>
                    </div>

                    <form wire:submit="updateTicketMeta" class="mt-4 grid gap-3 rounded-[6px] border-2 border-stark-border bg-stark-surface2 p-3 sm:grid-cols-4">
                        <div>
                            <label for="meta-status" class="block text-[11px] font-semibold text-stark-dark">Estado</label>
                            <select id="meta-status" wire:model="newStatus" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-2 py-1.5 text-xs text-stark-text">
                                @foreach (\App\Enums\SupportTicketStatus::cases() as $st)
                                    <option value="{{ $st->value }}">{{ $st->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="meta-priority" class="block text-[11px] font-semibold text-stark-dark">Prioridad</label>
                            <select id="meta-priority" wire:model="newPriority" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-2 py-1.5 text-xs text-stark-text">
                                @foreach (\App\Enums\SupportTicketPriority::cases() as $prio)
                                    <option value="{{ $prio->value }}">{{ $prio->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="meta-assignee" class="block text-[11px] font-semibold text-stark-dark">Responsable</label>
                            <select id="meta-assignee" wire:model="assignedLandlordUserId" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-2 py-1.5 text-xs text-stark-text">
                                <option value="">Sin asignar</option>
                                @foreach ($this->landlordOperators as $op)
                                    <option value="{{ $op->id }}">{{ $op->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="flex items-end">
                            <button type="submit" class="w-full rounded-[6px] border-2 border-stark-dark bg-stark-dark px-3 py-1.5 text-xs font-semibold text-stark-surface">
                                Guardar
                            </button>
                        </div>
                    </form>

                    @if (is_array($diag))
                        <div class="mt-4 rounded-[6px] border-2 border-stark-dark bg-stark-bg p-3.5 text-xs">
                            <p class="font-display font-bold text-stark-dark">Diagnóstico técnico sin PHI (sin impersonación clínica)</p>
                            <div class="mt-2 grid gap-2 sm:grid-cols-2">
                                <p><span class="text-stark-muted">Plan / Suscripción:</span> <strong>{{ $diag['plan_name'] }}</strong> ({{ $diag['subscription_status'] }})</p>
                                <p><span class="text-stark-muted">Estado clínica:</span> <strong>{{ $diag['tenant_status'] }}</strong></p>
                                <p><span class="text-stark-muted">X-Request-Id:</span> <span class="font-mono">{{ $diag['request_id'] ?: '—' }}</span></p>
                                <p><span class="text-stark-muted">Ruta / Rol:</span> <span class="font-mono">{{ $diag['route'] ?: '—' }}</span> ({{ $diag['role'] ?: '—' }})</p>
                                <p><span class="text-stark-muted">Fallos Fluvia 24h:</span> <span class="font-mono font-bold tabular-nums">{{ $diag['erp_failures_24h'] }}</span></p>
                                <p><span class="text-stark-muted">RIPS rechazados / pendientes 7d:</span> <span class="font-mono font-bold tabular-nums">{{ $diag['rips_rejected_7d'] }} / {{ $diag['rips_pending_7d'] }}</span></p>
                                <p><span class="text-stark-muted">Google Calendar activos / error:</span> <span class="font-mono font-bold tabular-nums">{{ $diag['calendar_syncs_active'] }} / {{ $diag['calendar_syncs_error'] }}</span></p>
                            </div>
                        </div>
                    @endif

                    <div class="mt-4 flex flex-col gap-3">
                        @foreach ($ticket->messages as $msg)
                            <article wire:key="ll-msg-{{ $msg->id }}" class="rounded-[6px] border-2 p-3.5 {{ $msg->is_internal_note ? 'border-stark-warning bg-stark-warning/10' : ($msg->is_from_landlord ? 'border-stark-dark bg-stark-surface2' : 'border-stark-border bg-stark-bg') }}">
                                <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                    <div class="flex items-center gap-2">
                                        <span class="font-display font-bold text-stark-dark">{{ $msg->author?->name ?? 'Usuario' }}</span>
                                        @if ($msg->is_internal_note)
                                            <span class="rounded-xs border border-stark-dark bg-stark-surface px-1.5 py-0.5 text-[11px] font-bold text-stark-dark">
                                                Nota interna (solo Landlord)
                                            </span>
                                        @elseif ($msg->is_from_landlord)
                                            <span class="rounded-xs border border-stark-dark bg-stark-dark px-1.5 py-0.5 text-[11px] font-bold text-stark-surface">
                                                Respuesta pública
                                            </span>
                                        @endif
                                    </div>
                                    <span class="font-mono text-stark-muted">{{ $msg->created_at?->timezone('America/Bogota')->format('Y-m-d H:i') }}</span>
                                </div>
                                <p class="mt-2 whitespace-pre-line text-sm text-stark-text">{{ $msg->body }}</p>

                                @if ($msg->is_from_landlord && ! $msg->is_internal_note)
                                    <div class="mt-2 flex justify-end">
                                        <button
                                            type="button"
                                            wire:click="promoteReplyToGuide({{ $msg->id }})"
                                            class="rounded-xs border border-stark-dark bg-stark-surface px-2 py-0.5 text-[11px] font-semibold text-stark-dark"
                                        >
                                            Promover a guía (borrador)
                                        </button>
                                    </div>
                                @endif

                                @if ($msg->attachments->isNotEmpty())
                                    <div class="mt-2.5 flex flex-wrap gap-2">
                                        @foreach ($msg->attachments as $att)
                                            @if ($att->isPurged())
                                                <span class="rounded-xs border border-stark-border bg-stark-surface px-2 py-1 text-xs text-stark-muted">
                                                    {{ $att->original_name }} (purgado)
                                                </span>
                                            @else
                                                <a
                                                    href="{{ $this->attachmentDownloadUrl($att) }}"
                                                    class="inline-flex items-center rounded-xs border-2 border-stark-dark bg-stark-surface px-2.5 py-1 text-xs font-semibold text-stark-dark"
                                                >
                                                    Descargar {{ $att->original_name }}
                                                </a>
                                            @endif
                                        @endforeach
                                    </div>
                                @endif
                            </article>
                        @endforeach
                    </div>

                    <form wire:submit="requestSensitiveVerification" class="mt-4 rounded-[6px] border-2 border-stark-border bg-stark-surface2 p-3 text-xs">
                        <p class="font-display font-bold text-stark-dark">Verificación de solicitud sensible (correo AdminIps)</p>
                        <div class="mt-2 grid gap-2 sm:grid-cols-3">
                            <select aria-label="Tipo de acción sensible" wire:model="sensitiveActionType" class="rounded-[6px] border-2 border-stark-dark bg-stark-surface px-2 py-1.5 text-xs text-stark-text">
                                @foreach (\App\Enums\SensitiveSupportActionType::cases() as $sType)
                                    <option value="{{ $sType->value }}">{{ $sType->label() }}</option>
                                @endforeach
                            </select>
                            <input
                                type="text"
                                aria-label="Resumen de solicitud sensible"
                                wire:model="sensitiveSummary"
                                placeholder="Resumen del cambio solicitado"
                                class="rounded-[6px] border-2 border-stark-dark bg-stark-surface px-2.5 py-1.5 text-xs text-stark-text"
                            />
                            <button type="submit" class="rounded-[6px] border-2 border-stark-dark bg-stark-dark px-3 py-1.5 font-semibold text-stark-surface">
                                Enviar confirmación
                            </button>
                        </div>
                        @error('sensitiveSummary') <p class="mt-1 text-xs font-medium text-stark-danger">{{ $message }}</p> @enderror

                        @if ($ticket->sensitiveVerifications->isNotEmpty())
                            <div class="mt-2 flex flex-col gap-1">
                                @foreach ($ticket->sensitiveVerifications as $ver)
                                    <p wire:key="sens-ver-{{ $ver->id }}" class="text-[11px] text-stark-text">
                                        <strong>{{ $ver->action_type->label() }}:</strong> {{ $ver->summary }} —
                                        @if ($ver->isVerified())
                                            <span class="font-bold text-stark-dark">Confirmada por {{ $ver->verifier?->name }}</span>
                                        @elseif ($ver->isExpired())
                                            <span class="text-stark-danger">Expirada</span>
                                        @else
                                            <span class="text-stark-muted">Pendiente de confirmación</span>
                                        @endif
                                    </p>
                                @endforeach
                            </div>
                        @endif
                    </form>

                    <form wire:submit="sendReply" class="mt-5 border-t-2 border-stark-border pt-4">
                        <div class="mb-2 flex flex-wrap items-center gap-1.5">
                            <span class="text-xs font-semibold text-stark-muted">Macros rápidas:</span>
                            @foreach ($this->macros as $key => $macro)
                                <button
                                    type="button"
                                    wire:click="applyMacro('{{ $key }}')"
                                    class="rounded-xs border border-stark-dark bg-stark-surface2 px-2 py-0.5 text-xs font-semibold text-stark-dark hover:bg-stark-surface"
                                >
                                    {{ $macro['label'] }}
                                </button>
                            @endforeach
                        </div>

                        <label for="landlord-reply-body" class="sr-only">Mensaje de respuesta o nota interna</label>
                        <textarea id="landlord-reply-body" wire:model="replyBody" rows="4" placeholder="Escribe una respuesta para la clínica o una nota interna..." class="w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 text-sm text-stark-text"></textarea>
                        @error('replyBody') <p class="mt-1 text-xs font-medium text-stark-danger">{{ $message }}</p> @enderror

                        <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                            <label class="flex items-center gap-2 text-xs font-semibold text-stark-dark">
                                <input type="checkbox" wire:model="isInternalNote" class="rounded-xs border-2 border-stark-dark" />
                                <span>Guardar como nota interna (nunca visible para la clínica)</span>
                            </label>

                            <button type="submit" class="rounded-[6px] border-2 border-stark-dark bg-stark-dark px-4 py-2 text-sm font-semibold text-stark-surface shadow-brutal-sm">
                                {{ $isInternalNote ? 'Guardar nota interna' : 'Enviar respuesta pública' }}
                            </button>
                        </div>
                    </form>
                </div>
            @else
                <div class="rounded-[8px] border-2 border-dashed border-stark-border bg-stark-surface p-10 text-center text-sm text-stark-muted">
                    Selecciona un ticket de la cola para ver su diagnóstico técnico sin PHI, responder o registrar notas internas.
                </div>
            @endif
        </div>
    </div>
</section>
