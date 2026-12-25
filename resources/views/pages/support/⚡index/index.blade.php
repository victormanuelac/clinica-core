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
            <a
                href="{{ route('status.index') }}"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex items-center rounded-[6px] border-2 border-stark-dark bg-stark-surface2 px-3.5 py-2 text-sm font-semibold text-stark-dark shadow-brutal-sm"
            >
                Estado del servicio
            </a>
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
        <p class="font-display font-bold text-stark-dark">Política Cero PHI, canal alterno y aviso contra suplantación</p>
        <p class="mt-1 text-stark-muted">
            Nunca incluyas cédulas, nombres ni historias clínicas de pacientes en tickets o capturas. Canal alterno si no puedes acceder al portal:
            <strong class="font-mono text-stark-dark">{{ config('clinica.support.fallback_email') }}</strong>.
            Clinica Core jamás te pedirá contraseñas, códigos 2FA ni datos clínicos por correo o WhatsApp.
        </p>
    </div>

    @if (session('status'))
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface p-3.5 text-sm font-semibold text-stark-dark shadow-brutal-sm">
            {{ session('status') }}
        </div>
    @endif

    <div class="flex flex-wrap gap-2 border-b-2 border-stark-border pb-3">
        <button
            type="button"
            wire:click="$set('activeTab', 'tickets')"
            class="rounded-[6px] border-2 border-stark-dark px-3.5 py-1.5 text-sm font-semibold {{ $activeTab === 'tickets' ? 'bg-stark-dark text-stark-surface shadow-brutal-sm' : 'bg-stark-surface text-stark-dark' }}"
        >
            Tickets de soporte
        </button>
        <button
            type="button"
            wire:click="$set('activeTab', 'guides')"
            class="rounded-[6px] border-2 border-stark-dark px-3.5 py-1.5 text-sm font-semibold {{ $activeTab === 'guides' ? 'bg-stark-dark text-stark-surface shadow-brutal-sm' : 'bg-stark-surface text-stark-dark' }}"
        >
            Guías y capacitaciones ({{ $this->helpArticles->count() }})
        </button>
        <button
            type="button"
            wire:click="$set('activeTab', 'onboarding')"
            class="rounded-[6px] border-2 border-stark-dark px-3.5 py-1.5 text-sm font-semibold {{ $activeTab === 'onboarding' ? 'bg-stark-dark text-stark-surface shadow-brutal-sm' : 'bg-stark-surface text-stark-dark' }}"
        >
            Puesta en marcha IPS ({{ $this->onboardingChecklist['completed_count'] }}/{{ $this->onboardingChecklist['total_count'] }})
        </button>
        @if ($this->isAdminIps)
            <button
                type="button"
                wire:click="$set('activeTab', 'channels')"
                class="rounded-[6px] border-2 border-stark-dark px-3.5 py-1.5 text-sm font-semibold {{ $activeTab === 'channels' ? 'bg-stark-dark text-stark-surface shadow-brutal-sm' : 'bg-stark-surface text-stark-dark' }}"
            >
                Canales Telegram / WhatsApp
            </button>
        @endif
        <button
            type="button"
            wire:click="$set('activeTab', 'suggestions')"
            class="rounded-[6px] border-2 border-stark-dark px-3.5 py-1.5 text-sm font-semibold {{ $activeTab === 'suggestions' ? 'bg-stark-dark text-stark-surface shadow-brutal-sm' : 'bg-stark-surface text-stark-dark' }}"
        >
            Sugerencias ({{ $this->publicSuggestions->count() }})
        </button>
    </div>

    @if ($this->isAdminIps && $this->currentQuarterNps === null)
        <div class="rounded-[8px] border-2 border-stark-dark bg-stark-surface p-4 shadow-brutal-sm">
            <p class="font-display text-sm font-bold text-stark-dark">
                Encuesta NPS trimestral ({{ \App\Actions\Support\SubmitSupportNpsAction::currentQuarter() }}): ¿Qué tan probable es que recomiendes Clinica Core a otra IPS?
            </p>
            <div class="mt-2.5 flex flex-wrap gap-1.5">
                @for ($n = 0; $n <= 10; $n++)
                    <button
                        type="button"
                        wire:click="submitNps({{ $n }})"
                        class="rounded-xs border-2 border-stark-dark bg-stark-surface2 px-2.5 py-1 font-mono text-xs font-bold text-stark-dark hover:bg-stark-dark hover:text-stark-surface"
                    >
                        {{ $n }}
                    </button>
                @endfor
            </div>
            <label for="support-nps-comment" class="sr-only">Comentario opcional de NPS</label>
            <input
                id="support-nps-comment"
                type="text"
                wire:model="npsComment"
                placeholder="Comentario breve opcional (sin datos de pacientes)"
                class="mt-2.5 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-1.5 text-xs text-stark-text"
            />
        </div>
    @endif

    @if ($activeTab === 'guides')
        <div class="flex flex-col gap-4">
            <div class="max-w-md">
                <label for="support-help-search" class="sr-only">Buscar guías y micro-capacitaciones</label>
                <input
                    id="support-help-search"
                    type="search"
                    wire:model.live.debounce.300ms="helpSearch"
                    placeholder="Buscar guías (RIPS, HCE, CUCON, Google Calendar...)"
                    class="w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 text-sm text-stark-text"
                />
            </div>

            <div class="grid gap-4 md:grid-cols-2">
                @forelse ($this->helpArticles as $article)
                    <article wire:key="guide-card-{{ $article->id }}" class="rounded-[8px] border-2 border-stark-dark bg-stark-surface p-4 shadow-brutal-sm">
                        <div class="flex items-center justify-between gap-2 text-xs">
                            <span class="rounded-xs border border-stark-dark bg-stark-surface2 px-2 py-0.5 font-semibold text-stark-dark">
                                {{ $article->kind->label() }}
                            </span>
                            <span class="font-mono text-stark-muted">{{ $article->estimated_minutes }} min</span>
                        </div>
                        <h2 class="mt-2 font-display text-base font-bold text-stark-dark">{{ $article->title }}</h2>
                        @if ($article->summary)
                            <p class="mt-1 text-xs text-stark-muted">{{ $article->summary }}</p>
                        @endif
                        <p class="mt-3 whitespace-pre-line text-sm text-stark-text">{{ $article->content_markdown }}</p>
                        @if ($article->video_url)
                            <a
                                href="{{ $article->video_url }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="mt-3 inline-flex rounded-[6px] border-2 border-stark-dark bg-stark-dark px-3 py-1.5 text-xs font-semibold text-stark-surface"
                            >
                                Ver micro-capacitación
                            </a>
                        @endif
                    </article>
                @empty
                    <div class="rounded-[8px] border-2 border-dashed border-stark-border bg-stark-surface p-8 text-center text-sm text-stark-muted md:col-span-2">
                        No hay guías que coincidan con tu búsqueda o plan contratado.
                    </div>
                @endforelse
            </div>
        </div>
    @elseif ($activeTab === 'onboarding')
        @php($checklist = $this->onboardingChecklist)
        <div class="rounded-[8px] border-[2.5px] border-stark-dark bg-stark-surface p-5 shadow-brutal">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b-2 border-stark-border pb-3">
                <div>
                    <h2 class="font-display text-lg font-bold text-stark-dark">Lista de puesta en marcha de tu IPS</h2>
                    <p class="text-xs text-stark-muted">Progreso verificado automáticamente contra la configuración real de tu sede.</p>
                </div>
                <span class="rounded-[6px] border-2 border-stark-dark bg-stark-surface2 px-3 py-1 font-mono text-sm font-bold tabular-nums text-stark-dark">
                    {{ $checklist['completed_count'] }} / {{ $checklist['total_count'] }} ({{ $checklist['percent'] }}%)
                </span>
            </div>

            <div class="mt-4 flex flex-col gap-3">
                @foreach ($checklist['steps'] as $step)
                    <div wire:key="onb-step-{{ $step['key'] }}" class="flex flex-wrap items-center justify-between gap-3 rounded-[6px] border-2 p-3.5 {{ $step['completed'] ? 'border-stark-dark bg-stark-surface2' : 'border-stark-border bg-stark-bg' }}">
                        <div>
                            <p class="font-display text-sm font-bold text-stark-dark">
                                {{ $step['completed'] ? '[LISTO] ' : '[PENDIENTE] ' }}{{ $step['title'] }}
                            </p>
                            <p class="mt-0.5 text-xs text-stark-muted">{{ $step['description'] }}</p>
                        </div>
                        <a
                            href="{{ route($step['route_name']) }}"
                            wire:navigate
                            class="rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-1.5 text-xs font-semibold text-stark-dark"
                        >
                            Ir al módulo
                        </a>
                    </div>
                @endforeach
            </div>
        </div>
    @elseif ($activeTab === 'channels' && $this->isAdminIps)
        <div class="grid gap-6 lg:grid-cols-2">
            <form wire:submit="saveTelegramChannel" class="rounded-[8px] border-[2.5px] border-stark-dark bg-stark-surface p-5 shadow-brutal">
                <div class="flex items-center justify-between border-b-2 border-stark-border pb-3">
                    <div>
                        <h2 class="font-display text-lg font-bold text-stark-dark">Canal Telegram de la sede</h2>
                        <p class="text-xs text-stark-muted">Avisos sin cuerpo de ticket ni PHI hacia tu grupo o chat administrativo.</p>
                    </div>
                    <label class="flex items-center gap-2 text-xs font-bold text-stark-dark">
                        <input type="checkbox" wire:model="telegramEnabled" class="rounded-xs border-2 border-stark-dark" />
                        <span>Activo</span>
                    </label>
                </div>

                <div class="mt-4 flex flex-col gap-3">
                    <div>
                        <label for="tg-chat-id" class="block text-xs font-semibold text-stark-dark">Chat ID destino</label>
                        <input id="tg-chat-id" type="text" wire:model="telegramChatId" placeholder="-1001234567890" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 font-mono text-sm text-stark-text" />
                        @error('destination') <p class="mt-1 text-xs font-medium text-stark-danger">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="tg-bot-token" class="block text-xs font-semibold text-stark-dark">
                            Bot Token {{ $this->telegramChannel?->hasCredentials() ? '(guardado cifrado, deja vacío para conservar)' : '' }}
                        </label>
                        <input id="tg-bot-token" type="password" wire:model="telegramBotToken" autocomplete="off" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 font-mono text-sm text-stark-text" />
                        @error('botToken') <p class="mt-1 text-xs font-medium text-stark-danger">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex flex-col gap-1.5 rounded-[6px] border border-stark-border bg-stark-surface2 p-3 text-xs">
                        <label class="flex items-center gap-2"><input type="checkbox" wire:model="telegramNotifyReply" class="rounded-xs border-2 border-stark-dark" /><span>Avisar cuando soporte responda un ticket</span></label>
                        <label class="flex items-center gap-2"><input type="checkbox" wire:model="telegramNotifyStatus" class="rounded-xs border-2 border-stark-dark" /><span>Avisar cambios de estado de tickets</span></label>
                        <label class="flex items-center gap-2"><input type="checkbox" wire:model="telegramNotifyIncident" class="rounded-xs border-2 border-stark-dark" /><span>Avisar incidentes y mantenimientos globales</span></label>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <button type="submit" class="rounded-[6px] border-2 border-stark-dark bg-stark-dark px-4 py-2 text-xs font-semibold text-stark-surface shadow-brutal-sm">
                            Guardar Telegram
                        </button>
                        @if ($this->telegramChannel?->hasCredentials())
                            <button type="button" wire:click="testTelegramChannel" class="rounded-[6px] border-2 border-stark-dark bg-stark-surface2 px-3.5 py-2 text-xs font-semibold text-stark-dark">
                                Enviar prueba
                            </button>
                        @endif
                    </div>
                </div>
            </form>

            <form wire:submit="saveWhatsAppChannel" class="rounded-[8px] border-[2.5px] border-stark-dark bg-stark-surface p-5 shadow-brutal">
                <div class="flex items-center justify-between border-b-2 border-stark-border pb-3">
                    <div>
                        <h2 class="font-display text-lg font-bold text-stark-dark">Canal WhatsApp Business</h2>
                        <p class="text-xs text-stark-muted">Avisos operativos vía WhatsApp Cloud API sin PHI ni solicitudes sensibles.</p>
                    </div>
                    <label class="flex items-center gap-2 text-xs font-bold text-stark-dark">
                        <input type="checkbox" wire:model="whatsappEnabled" class="rounded-xs border-2 border-stark-dark" />
                        <span>Activo</span>
                    </label>
                </div>

                <div class="mt-4 flex flex-col gap-3">
                    <div>
                        <label for="wa-phone" class="block text-xs font-semibold text-stark-dark">Teléfono administrativo destino (con indicativo)</label>
                        <input id="wa-phone" type="text" wire:model="whatsappPhone" placeholder="+573001234567" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 font-mono text-sm text-stark-text" />
                    </div>
                    <div>
                        <label for="wa-phone-id" class="block text-xs font-semibold text-stark-dark">Meta Phone Number ID</label>
                        <input id="wa-phone-id" type="text" wire:model="whatsappPhoneNumberId" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 font-mono text-sm text-stark-text" />
                    </div>
                    <div>
                        <label for="wa-token" class="block text-xs font-semibold text-stark-dark">
                            Access Token {{ $this->whatsappChannel?->hasCredentials() ? '(guardado cifrado, deja vacío para conservar)' : '' }}
                        </label>
                        <input id="wa-token" type="password" wire:model="whatsappAccessToken" autocomplete="off" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 font-mono text-sm text-stark-text" />
                        @error('whatsappToken') <p class="mt-1 text-xs font-medium text-stark-danger">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex flex-col gap-1.5 rounded-[6px] border border-stark-border bg-stark-surface2 p-3 text-xs">
                        <label class="flex items-center gap-2"><input type="checkbox" wire:model="whatsappNotifyReply" class="rounded-xs border-2 border-stark-dark" /><span>Avisar cuando soporte responda un ticket</span></label>
                        <label class="flex items-center gap-2"><input type="checkbox" wire:model="whatsappNotifyStatus" class="rounded-xs border-2 border-stark-dark" /><span>Avisar cambios de estado de tickets</span></label>
                        <label class="flex items-center gap-2"><input type="checkbox" wire:model="whatsappNotifyIncident" class="rounded-xs border-2 border-stark-dark" /><span>Avisar incidentes y mantenimientos globales</span></label>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <button type="submit" class="rounded-[6px] border-2 border-stark-dark bg-stark-dark px-4 py-2 text-xs font-semibold text-stark-surface shadow-brutal-sm">
                            Guardar WhatsApp
                        </button>
                        @if ($this->whatsappChannel?->hasCredentials())
                            <button type="button" wire:click="testWhatsAppChannel" class="rounded-[6px] border-2 border-stark-dark bg-stark-surface2 px-3.5 py-2 text-xs font-semibold text-stark-dark">
                                Enviar prueba
                            </button>
                        @endif
                    </div>
                </div>
            </form>
        </div>
    @elseif ($activeTab === 'suggestions')
        <div class="grid gap-6 lg:grid-cols-12">
            <form wire:submit="submitSuggestion" class="rounded-[8px] border-[2.5px] border-stark-dark bg-stark-surface p-5 shadow-brutal lg:col-span-5">
                <h2 class="font-display text-lg font-bold text-stark-dark">Proponer una mejora</h2>
                <p class="mt-1 text-xs text-stark-muted">Las sugerencias aprobadas se publican de forma anónima sin mostrar el nombre de tu clínica.</p>
                <div class="mt-4 flex flex-col gap-3">
                    <div>
                        <label for="sug-cat" class="block text-xs font-semibold text-stark-dark">Módulo</label>
                        <select id="sug-cat" wire:model="suggestionCategory" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 text-sm text-stark-text">
                            @foreach (\App\Enums\SupportTicketCategory::cases() as $cat)
                                <option value="{{ $cat->value }}">{{ $cat->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="sug-title" class="block text-xs font-semibold text-stark-dark">Título de la idea</label>
                        <input id="sug-title" type="text" wire:model="suggestionTitle" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 text-sm text-stark-text" />
                        @error('suggestionTitle') <p class="mt-1 text-xs font-medium text-stark-danger">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="sug-desc" class="block text-xs font-semibold text-stark-dark">Descripción (sin datos de pacientes)</label>
                        <textarea id="sug-desc" wire:model="suggestionDescription" rows="4" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 text-sm text-stark-text"></textarea>
                        @error('suggestionDescription') <p class="mt-1 text-xs font-medium text-stark-danger">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" class="rounded-[6px] border-2 border-stark-dark bg-stark-dark px-4 py-2 text-sm font-semibold text-stark-surface shadow-brutal-sm">
                        Enviar a moderación
                    </button>
                </div>
            </form>

            <div class="flex flex-col gap-3 lg:col-span-7">
                @forelse ($this->publicSuggestions as $sug)
                    @php($hasVoted = in_array($sug->id, $this->votedSuggestionIds, true))
                    <article wire:key="pub-sug-{{ $sug->id }}" class="flex items-start justify-between gap-4 rounded-[8px] border-2 border-stark-dark bg-stark-surface p-4 shadow-brutal-sm">
                        <div>
                            <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                                <span class="rounded-xs border border-stark-dark bg-stark-surface2 px-2 py-0.5 font-semibold text-stark-dark">{{ $sug->status->label() }}</span>
                                <span class="rounded-xs border border-stark-dark bg-stark-bg px-2 py-0.5 font-semibold text-stark-dark">{{ $sug->category->label() }}</span>
                            </div>
                            <h3 class="mt-1.5 font-display text-base font-bold text-stark-dark">{{ $sug->title }}</h3>
                            <p class="mt-1 whitespace-pre-line text-sm text-stark-text">{{ $sug->description }}</p>
                            @if ($sug->landlord_note)
                                <p class="mt-2 rounded-xs border border-stark-border bg-stark-surface2 px-2.5 py-1.5 text-xs text-stark-dark">
                                    <strong>Nota de producto:</strong> {{ $sug->landlord_note }}
                                </p>
                            @endif
                        </div>

                        <button
                            type="button"
                            wire:click="toggleSuggestionVote({{ $sug->id }})"
                            class="shrink-0 rounded-[6px] border-2 border-stark-dark px-3 py-2 text-center font-mono text-xs font-bold {{ $hasVoted ? 'bg-stark-dark text-stark-surface' : 'bg-stark-surface2 text-stark-dark' }}"
                        >
                            ▲ {{ $sug->votes_count }}
                        </button>
                    </article>
                @empty
                    <div class="rounded-[8px] border-2 border-dashed border-stark-border bg-stark-surface p-8 text-center text-sm text-stark-muted">
                        Aún no hay sugerencias aprobadas para votar.
                    </div>
                @endforelse
            </div>
        </div>
    @endif

    @if ($activeTab === 'tickets')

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
                    <input id="support-subject" type="text" wire:model="subject" placeholder="Ej. Error RVC095 al validar Nota de Ajuste en MUV" class="mt-1 w-full rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3 py-2 text-sm text-stark-text" />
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
    @endif
</section>
