<section class="mx-auto flex w-full max-w-7xl flex-col gap-6 p-4 lg:p-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-2 border-stark-dark pb-4">
        <div>
            <h1 class="font-display text-2xl font-bold tracking-tight text-stark-dark">
                Centro de soporte técnico
            </h1>
            <p class="mt-1 text-sm text-stark-muted">
                Solicitudes numeradas con seguimiento de SLA y protección estricta de datos clínicos (Ley 1581).
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @can('exportHistory', \App\Models\SupportTicket::class)
                <button
                    type="button"
                    wire:click="exportHistoryCsv"
                    class="inline-flex items-center rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3.5 py-2 text-sm font-semibold text-stark-dark shadow-brutal-sm"
                >
                    Exportar historial CSV
                </button>
            @endcan

            <button
                type="button"
                wire:click="openCreateForm"
                class="inline-flex items-center rounded-[6px] border-2 border-stark-dark bg-stark-dark px-4 py-2 text-sm font-semibold text-stark-surface shadow-brutal-sm"
            >
                + Nuevo ticket
            </button>
        </div>
    </div>

    <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface2 p-3.5 text-xs text-stark-text">
        <p class="font-display font-bold text-stark-dark">Política Cero PHI y aviso contra suplantación</p>
        <p class="mt-1 text-stark-muted">
            Nunca incluyas cédulas, nombres ni historias clínicas de pacientes en tickets o capturas. Clinica Core jamás te pedirá contraseñas, códigos 2FA ni datos clínicos por correo o WhatsApp.
        </p>
    </div>

    @if ($showCreateForm)
        <form wire:submit="createTicket" class="rounded-[8px] border-[2.5px] border-stark-dark bg-stark-surface p-5 shadow-brutal">
            <div class="flex items-center justify-between gap-3 border-b-2 border-stark-border pb-3">
                <h2 class="font-display text-lg font-bold text-stark-dark">Nueva solicitud de soporte</h2>
                <button type="button" wire:click="closeCreateForm" class="text-sm font-semibold text-stark-muted hover:text-stark-dark">
                    Cancelar
                </button>
            </div>

            <div class="mt-4 grid gap-4 md:grid-cols-2">
                <div>
                    <label for="support-category" class="block text-xs font-semibold text-stark-dark">Módulo / categoría</label>
                    <select id="support-category" wire:model="category" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 text-sm text-stark-text">
                        @foreach (\App\Enums\SupportTicketCategory::cases() as $cat)
                            <option value="{{ $cat->value }}">{{ $cat->label() }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="support-priority" class="block text-xs font-semibold text-stark-dark">Prioridad operativa</label>
                    <select id="support-priority" wire:model="priority" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 text-sm text-stark-text">
                        @foreach (\App\Enums\SupportTicketPriority::cases() as $prio)
                            <option value="{{ $prio->value }}">{{ $prio->label() }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="md:col-span-2">
                    <label for="support-subject" class="block text-xs font-semibold text-stark-dark">Asunto (sin nombres ni cédulas de pacientes)</label>
                    <input id="support-subject" type="text" wire:model="subject" placeholder="Ej. Error RVC014 al validar Nota RS en MUV" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 text-sm text-stark-text" />
                    @error('subject') <p class="mt-1 text-xs font-medium text-stark-danger">{{ $message }}</p> @enderror
                </div>

                <div class="md:col-span-2">
                    <label for="support-body" class="block text-xs font-semibold text-stark-dark">Descripción del problema</label>
                    <textarea id="support-body" wire:model="body" rows="4" placeholder="Describe los pasos, pantalla y mensaje técnico que observaste..." class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 text-sm text-stark-text"></textarea>
                    @error('body') <p class="mt-1 text-xs font-medium text-stark-danger">{{ $message }}</p> @enderror
                </div>

                @if ($contextRequestId !== '')
                    <div class="md:col-span-2 rounded-[6px] border-2 border-stark-border bg-stark-surface2 px-3 py-2 text-xs">
                        <span class="font-semibold text-stark-dark">Referencia técnica adjunta:</span>
                        <span class="font-mono text-stark-text">{{ $contextRequestId }}</span>
                        @if ($contextRoute !== '')
                            · Ruta: <span class="font-mono text-stark-text">{{ $contextRoute }}</span>
                        @endif
                    </div>
                @endif

                <div class="md:col-span-2 rounded-[6px] border-2 border-stark-dark bg-stark-surface2 p-3.5">
                    <label for="support-attachment" class="block text-xs font-semibold text-stark-dark">
                        Adjunto opcional (PNG, JPG, WEBP o PDF, máximo 5 MB, con purga automática tras el cierre)
                    </label>
                    <input id="support-attachment" type="file" wire:model="attachment" accept=".png,.jpg,.jpeg,.webp,.pdf" class="mt-2 block w-full text-xs text-stark-text" />
                    @error('attachment') <p class="mt-1 text-xs font-medium text-stark-danger">{{ $message }}</p> @enderror

                    <label class="mt-3 flex items-start gap-2 text-xs text-stark-text">
                        <input type="checkbox" wire:model="noPhiConfirmed" class="mt-0.5 rounded-xs border-2 border-stark-dark" />
                        <span>Confirmo bajo responsabilidad institucional que el archivo adjunto <strong>no expone cédulas, nombres ni historias clínicas de pacientes</strong>.</span>
                    </label>
                    @error('noPhiConfirmed') <p class="mt-1 text-xs font-medium text-stark-danger">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="mt-4 flex justify-end gap-2">
                <button type="button" wire:click="closeCreateForm" class="rounded-[6px] border-2 border-stark-dark bg-stark-surface px-4 py-2 text-sm font-semibold text-stark-dark">
                    Cancelar
                </button>
                <button type="submit" class="rounded-[6px] border-2 border-stark-dark bg-stark-dark px-4 py-2 text-sm font-semibold text-stark-surface shadow-brutal-sm">
                    Enviar ticket
                </button>
            </div>
        </form>
    @endif

    <div class="grid gap-6 lg:grid-cols-12">
        <div class="flex flex-col gap-3 lg:col-span-5">
            <div class="flex flex-wrap gap-2">
                <input
                    type="search"
                    aria-label="Buscar ticket o asunto"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Buscar SUP-... o asunto"
                    class="min-w-[180px] flex-1 rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 text-sm text-stark-text"
                />
                <select wire:model.live="statusFilter" class="rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 text-sm text-stark-text">
                    <option value="">Todos los estados</option>
                    @foreach (\App\Enums\SupportTicketStatus::cases() as $st)
                        <option value="{{ $st->value }}">{{ $st->label() }}</option>
                    @endforeach
                </select>
            </div>

            <div class="flex flex-col gap-2.5">
                @forelse ($this->tickets as $item)
                    <button
                        type="button"
                        wire:key="ticket-card-{{ $item->id }}"
                        wire:click="selectTicket({{ $item->id }})"
                        class="w-full rounded-[6px] border-2 p-3.5 text-left transition {{ $selectedTicketId === $item->id ? 'border-stark-dark bg-stark-surface2 shadow-brutal-sm' : 'border-stark-border bg-stark-surface hover:border-stark-dark' }}"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-mono text-xs font-bold text-stark-dark">{{ $item->ticket_number }}</span>
                            <div class="flex items-center gap-1.5">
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
                            {{ $item->category->label() }} · {{ $item->requester?->name }} · {{ $item->created_at?->diffForHumans() }}
                        </p>
                    </button>
                @empty
                    <div class="rounded-[6px] border-2 border-dashed border-stark-border bg-stark-surface p-6 text-center text-sm text-stark-muted">
                        Aún no hay solicitudes de soporte registradas.
                    </div>
                @endforelse
            </div>

            <div>
                {{ $this->tickets->links() }}
            </div>
        </div>

        <div class="lg:col-span-7">
            @if ($this->selectedTicket)
                @php($ticket = $this->selectedTicket)
                <div class="rounded-[8px] border-[2.5px] border-stark-dark bg-stark-surface p-5 shadow-brutal">
                    <div class="flex flex-wrap items-start justify-between gap-3 border-b-2 border-stark-border pb-3">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-bold text-stark-dark">{{ $ticket->ticket_number }}</span>
                                <span class="rounded-xs border border-stark-dark bg-stark-surface2 px-2 py-0.5 text-xs font-semibold text-stark-dark">
                                    {{ $ticket->status->label() }}
                                </span>
                                <span class="rounded-xs border border-stark-dark bg-stark-bg px-2 py-0.5 text-xs font-semibold text-stark-text">
                                    {{ $ticket->priority->label() }}
                                </span>
                            </div>
                            <h2 class="mt-1.5 font-display text-lg font-bold text-stark-dark">{{ $ticket->subject }}</h2>
                            <p class="mt-0.5 text-xs text-stark-muted">
                                {{ $ticket->category->label() }} · SLA primera respuesta: <span class="font-mono tabular-nums">{{ $ticket->first_response_due_at->timezone('America/Bogota')->format('Y-m-d H:i') }} COT</span>
                            </p>
                        </div>
                    </div>

                    <div class="mt-4 flex flex-col gap-3">
                        @foreach ($ticket->publicMessages as $msg)
                            <article wire:key="pub-msg-{{ $msg->id }}" class="rounded-[6px] border-2 p-3.5 {{ $msg->is_from_landlord ? 'border-stark-dark bg-stark-surface2' : 'border-stark-border bg-stark-bg' }}">
                                <div class="flex items-center justify-between gap-2 text-xs">
                                    <span class="font-display font-bold text-stark-dark">
                                        {{ $msg->is_from_landlord ? 'Soporte Clinica Core' : ($msg->author?->name ?? 'Usuario clínica') }}
                                    </span>
                                    <span class="font-mono text-stark-muted">{{ $msg->created_at?->timezone('America/Bogota')->format('Y-m-d H:i') }}</span>
                                </div>
                                <p class="mt-2 whitespace-pre-line text-sm text-stark-text">{{ $msg->body }}</p>

                                @if ($msg->attachments->isNotEmpty())
                                    <div class="mt-2.5 flex flex-wrap gap-2">
                                        @foreach ($msg->attachments as $att)
                                            @if ($att->isPurged())
                                                <span class="rounded-xs border border-stark-border bg-stark-surface px-2 py-1 text-xs text-stark-muted">
                                                    {{ $att->original_name }} (purgado por retención Ley 1581)
                                                </span>
                                            @else
                                                <a
                                                    href="{{ $this->attachmentDownloadUrl($att) }}"
                                                    class="inline-flex items-center gap-1 rounded-xs border-2 border-stark-dark bg-stark-surface px-2.5 py-1 text-xs font-semibold text-stark-dark"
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

                    @if ($ticket->status->isTerminal())
                        <div class="mt-5 rounded-[6px] border-2 border-stark-dark bg-stark-surface2 p-4">
                            <p class="font-display text-sm font-bold text-stark-dark">¿Cómo calificas la atención recibida?</p>
                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                @for ($star = 1; $star <= 5; $star++)
                                    <button
                                        type="button"
                                        wire:click="submitCsat({{ $star }})"
                                        class="rounded-[6px] border-2 border-stark-dark px-3 py-1.5 font-mono text-sm font-bold {{ $ticket->csat_score === $star ? 'bg-stark-dark text-stark-surface' : 'bg-stark-surface text-stark-dark' }}"
                                    >
                                        {{ $star }} ★
                                    </button>
                                @endfor
                            </div>
                            <label for="support-csat-comment" class="sr-only">Comentario opcional de calificación</label>
                            <input
                                id="support-csat-comment"
                                type="text"
                                wire:model="csatComment"
                                placeholder="Comentario breve opcional (sin datos de pacientes)"
                                class="mt-2.5 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-1.5 text-xs text-stark-text"
                            />
                            @if ($ticket->csat_score !== null)
                                <p class="mt-2 text-xs font-semibold text-stark-dark">
                                    Calificación registrada: {{ $ticket->csat_score }} / 5
                                </p>
                            @endif
                        </div>
                    @endif

                    @can('reply', $ticket)
                        <form wire:submit="sendReply" class="mt-5 border-t-2 border-stark-border pt-4">
                            <label for="reply-body" class="block text-xs font-semibold text-stark-dark">Agregar respuesta al hilo</label>
                            <textarea id="reply-body" wire:model="replyBody" rows="3" placeholder="Escribe detalles adicionales sin incluir PHI de pacientes..." class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 text-sm text-stark-text"></textarea>
                            @error('replyBody') <p class="mt-1 text-xs font-medium text-stark-danger">{{ $message }}</p> @enderror

                            <div class="mt-3 rounded-[6px] border border-stark-border bg-stark-surface2 p-3">
                                <input type="file" wire:model="replyAttachment" accept=".png,.jpg,.jpeg,.webp,.pdf" class="block w-full text-xs text-stark-text" />
                                @error('replyAttachment') <p class="mt-1 text-xs font-medium text-stark-danger">{{ $message }}</p> @enderror
                                <label class="mt-2 flex items-start gap-2 text-xs text-stark-text">
                                    <input type="checkbox" wire:model="replyNoPhiConfirmed" class="mt-0.5 rounded-xs border-2 border-stark-dark" />
                                    <span>Confirmo que el adjunto no expone cédulas, nombres ni historias clínicas de pacientes.</span>
                                </label>
                                @error('replyNoPhiConfirmed') <p class="mt-1 text-xs font-medium text-stark-danger">{{ $message }}</p> @enderror
                            </div>

                            <div class="mt-3 flex justify-end">
                                <button type="submit" class="rounded-[6px] border-2 border-stark-dark bg-stark-dark px-4 py-2 text-sm font-semibold text-stark-surface shadow-brutal-sm">
                                    Enviar respuesta
                                </button>
                            </div>
                        </form>
                    @endcan
                </div>
            @else
                <div class="rounded-[8px] border-2 border-dashed border-stark-border bg-stark-surface p-10 text-center text-sm text-stark-muted">
                    Selecciona un ticket de la izquierda para consultar el hilo, responder o calificar la atención.
                </div>
            @endif
        </div>
    </div>
</section>
