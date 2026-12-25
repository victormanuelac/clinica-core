@php
    $tz = $this->displayTimezone();
    $settings = $this->scheduleSettings;
    $board = $this->boardData;
    $kpis = $board['kpis'];
    $canBook = auth()->user()?->can('create', \App\Models\Appointment::class) ?? false;
    $canReschedule = auth()->user()?->can('create', \App\Models\Appointment::class) ?? false;
@endphp

<section class="flex w-full flex-col gap-5">
    {{-- Cabecera y controles principales --}}
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            {{-- unslop-anything-ignore heavy-weight --}}
            <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">Agenda clínica</h1>
            <p class="mt-1 text-sm text-stark-muted">
                Programación de consultorios, especialistas visitantes y disponibilidad con Google Calendar
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <x-stark-button :href="route('agenda.general')" variant="white" size="sm" wire:navigate>
                <flux:icon.calendar class="size-4" />
                Calendario general
            </x-stark-button>

            @can('viewAny', \App\Models\ClinicScheduleSetting::class)
                <x-stark-button :href="route('agenda.settings')" variant="white" size="sm" wire:navigate>
                    <flux:icon.cog-6-tooth class="size-4" />
                    Ajustes de agenda
                </x-stark-button>
            @endcan

            @can('create', \App\Models\Appointment::class)
                <x-stark-button
                    variant="brand"
                    wire:click="$toggle('showBookingForm')"
                    data-test="toggle-booking-form"
                >
                    <flux:icon.plus class="size-4" />
                    {{ $showBookingForm ? 'Cerrar formulario' : 'Agendar cita' }}
                </x-stark-button>
            @endcan
        </div>
    </div>

    <x-stark-validation-summary />

    @if ($this->erpConnection && $this->erpConnection->is_active && ! $this->erpConnection->cash_shift_open)
        <div role="status" class="rounded-[6px] border-2 border-stark-dark bg-stark-accent-bg px-4 py-3 text-xs font-semibold text-stark-dark shadow-brutal-sm">
            Turno de caja cerrado en Fluvia ERP: abra un turno en Fluvia antes de registrar cobros en efectivo desde recepción.
        </div>
    @endif

    @foreach ($board['warnings'] as $warning)
        <div wire:key="gcal-warn-{{ $loop->index }}" role="status" class="rounded-[6px] border-2 border-stark-dark bg-stark-accent-bg px-4 py-2.5 text-xs font-semibold text-stark-dark shadow-brutal-sm">
            {{ $warning }}
        </div>
    @endforeach

    {{-- Formulario de nueva cita (también prellenado al hacer clic en franja libre) --}}
    @if ($showBookingForm)
        @can('create', \App\Models\Appointment::class)
            <x-stark-card>
                <x-slot:header>
                    <div class="flex items-center justify-between">
                        <span class="font-display text-sm font-bold">Nueva cita ambulatoria</span>
                        <x-status-badge variant="info">Gmail Sync sin PHI</x-status-badge>
                    </div>
                </x-slot:header>

                <form wire:submit="bookAppointment" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div class="space-y-1.5">
                        <x-stark-input
                            name="patientSearch"
                            wire:model.live.debounce.200ms="patientSearch"
                            label="Buscar paciente (cédula o nombre)"
                            placeholder="Ej. 1020304050 o María..."
                        />
                        <x-stark-select name="patient_id" wire:model="patient_id" label="Paciente" required>
                            <option value="">Seleccione un paciente ({{ $this->patients->count() }})</option>
                            @foreach ($this->patients as $patient)
                                <option value="{{ $patient->id }}">
                                    {{ $patient->document_type->value }} {{ $patient->document_number_encrypted }} · {{ $patient->full_name_encrypted }}
                                </option>
                            @endforeach
                        </x-stark-select>
                    </div>

                    <x-stark-select name="professional_id" wire:model.live="professional_id" label="Profesional" required>
                        <option value="">Seleccione un profesional</option>
                        @foreach ($this->professionals as $professional)
                            <option value="{{ $professional->id }}">
                                {{ $professional->user?->name ?? 'Profesional' }} ({{ $professional->specialty }} · {{ $professional->contract_type->label() }})
                            </option>
                        @endforeach
                    </x-stark-select>

                    <x-stark-select name="visit_schedule_id" wire:model="visit_schedule_id" label="Jornada de visitante (opcional)">
                        <option value="">Consulta regular de planta</option>
                        @foreach ($this->visitSchedules as $schedule)
                            <option value="{{ $schedule->id }}">
                                {{ $schedule->professional?->user?->name }} · {{ $schedule->start_date->toDateString() }} ({{ max(0, $schedule->max_slots - (int) ($schedule->active_appointments_count ?? 0)) }} cupos)
                            </option>
                        @endforeach
                    </x-stark-select>

                    <x-stark-input name="starts_at" type="datetime-local" wire:model="starts_at" label="Inicio (hora local)" required />
                    <x-stark-input name="ends_at" type="datetime-local" wire:model="ends_at" label="Fin (hora local)" required />
                    <x-stark-input name="copay_amount" type="number" step="100" min="0" wire:model="copay_amount" label="Copago / Cuota moderadora (COP)" />

                    @if ($this->consultingRooms->isNotEmpty())
                        <x-stark-select name="consulting_room" wire:model="consulting_room" label="Consultorio">
                            <option value="">Según jornada / predeterminado</option>
                            @foreach ($this->consultingRooms as $room)
                                <option value="{{ $room->name }}">{{ $room->name }} ({{ $room->code }})</option>
                            @endforeach
                        </x-stark-select>
                    @else
                        <x-stark-input name="consulting_room" wire:model="consulting_room" label="Consultorio" placeholder="Consultorio 101" />
                    @endif

                    <div class="flex items-end justify-end gap-3 sm:col-span-2 lg:col-span-2">
                        <x-stark-button type="button" variant="white" wire:click="$set('showBookingForm', false)">
                            Cancelar
                        </x-stark-button>
                        <x-stark-button type="submit" variant="brand" data-test="submit-book-appointment">
                            Confirmar cita
                        </x-stark-button>
                    </div>
                </form>
            </x-stark-card>
        @endcan
    @endif

    {{-- KPIs del período visible --}}
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface px-3.5 py-2.5 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-muted">Citas en vista</p>
            <p class="mt-0.5 font-display text-xl font-bold tabular-nums text-stark-dark">{{ $kpis['total'] }}</p>
        </div>
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-success-bg px-3.5 py-2.5 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-success">Confirmadas</p>
            <p class="mt-0.5 font-display text-xl font-bold tabular-nums text-stark-dark">{{ $kpis['confirmed'] }}</p>
        </div>
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-info-bg px-3.5 py-2.5 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-info">Programadas / Sala</p>
            <p class="mt-0.5 font-display text-xl font-bold tabular-nums text-stark-dark">{{ $kpis['pending'] }}</p>
        </div>
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface2 px-3.5 py-2.5 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-muted">Atendidas</p>
            <p class="mt-0.5 font-display text-xl font-bold tabular-nums text-stark-dark">{{ $kpis['completed'] }}</p>
        </div>
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-danger-bg px-3.5 py-2.5 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-danger">Inasistencia / Cancel.</p>
            <p class="mt-0.5 font-display text-xl font-bold tabular-nums text-stark-dark">{{ $kpis['no_show'] + $kpis['cancelled'] }}</p>
        </div>
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-accent-bg px-3.5 py-2.5 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-accent">Ocupación estimada</p>
            <p class="mt-0.5 font-display text-xl font-bold tabular-nums text-stark-dark">{{ $kpis['occupancy_pct'] }}%</p>
        </div>
    </div>

    {{-- Barra de navegación temporal, selector de vista y filtros --}}
    <x-stark-card contentClass="p-4 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            {{-- Navegación temporal --}}
            <div class="flex flex-wrap items-center gap-2">
                <x-stark-button type="button" variant="white" size="sm" wire:click="goToday">
                    Hoy
                </x-stark-button>
                <x-stark-button type="button" variant="white" size="sm" wire:click="navigatePeriod(-1)" aria-label="Período anterior">
                    <flux:icon.chevron-left class="size-4" />
                </x-stark-button>
                <x-stark-button type="button" variant="white" size="sm" wire:click="navigatePeriod(1)" aria-label="Período siguiente">
                    <flux:icon.chevron-right class="size-4" />
                </x-stark-button>
                <div class="w-40">
                    <x-stark-input name="selectedDate" type="date" wire:model.live="selectedDate" aria-label="Fecha de agenda" />
                </div>
                <span class="font-display text-sm font-bold text-stark-dark">{{ $board['periodLabel'] }}</span>
            </div>

            {{-- Selector de vista principal + período --}}
            <div class="flex flex-wrap items-center gap-2">
                <div class="inline-flex rounded-[6px] border-2 border-stark-dark bg-stark-surface2 p-0.5 shadow-brutal-sm">
                    @foreach (['calendar' => 'Calendario', 'professional' => 'Por profesional', 'timeline' => 'Cronología', 'list' => 'Lista'] as $viewKey => $viewLabel)
                        <button
                            type="button"
                            wire:key="tab-view-{{ $viewKey }}"
                            wire:click="setView('{{ $viewKey }}')"
                            data-test="agenda-view-{{ $viewKey }}"
                            class="rounded-xs px-3 py-1.5 font-display text-xs font-bold transition-colors focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark {{ $view === $viewKey ? 'bg-stark-dark text-stark-surface' : 'text-stark-text hover:bg-stark-surface' }}"
                        >
                            {{ $viewLabel }}
                        </button>
                    @endforeach
                </div>

                @if ($view === 'calendar')
                    <div class="inline-flex rounded-[6px] border-2 border-stark-dark bg-stark-surface2 p-0.5 shadow-brutal-sm">
                        @foreach (['day' => 'Día', 'week' => 'Semana', 'month' => 'Mes'] as $pKey => $pLabel)
                            <button
                                type="button"
                                wire:key="tab-period-{{ $pKey }}"
                                wire:click="setPeriod('{{ $pKey }}')"
                                data-test="agenda-period-{{ $pKey }}"
                                class="rounded-xs px-2.5 py-1.5 font-display text-xs font-bold transition-colors focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark {{ $period === $pKey ? 'bg-stark-brand text-stark-surface' : 'text-stark-text hover:bg-stark-surface' }}"
                            >
                                {{ $pLabel }}
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        {{-- Filtros secundarios --}}
        <div class="flex flex-wrap items-center gap-3 border-t border-stark-border pt-3">
            <div class="w-full sm:w-64">
                <x-stark-search name="search" wire:model.live.debounce.300ms="search" placeholder="Paciente, cédula o código..." aria-label="Buscar citas" />
            </div>

            <div class="w-full sm:w-44">
                <x-stark-select name="filterStatus" wire:model.live="filterStatus" aria-label="Filtrar por estado">
                    <option value="">Todos los estados</option>
                    @foreach (\App\Enums\AppointmentStatus::cases() as $statusCase)
                        <option value="{{ $statusCase->value }}">{{ $statusCase->label() }}</option>
                    @endforeach
                </x-stark-select>
            </div>

            <div class="w-full sm:w-44">
                <x-stark-select name="filterContractType" wire:model.live="filterContractType" aria-label="Filtrar por vinculación">
                    <option value="">Planta y visitantes</option>
                    <option value="staff">Solo planta</option>
                    <option value="visiting_specialist">Solo visitantes</option>
                </x-stark-select>
            </div>

            <label class="inline-flex cursor-pointer items-center gap-2 rounded-[6px] border-2 border-stark-border bg-stark-surface px-3 py-2 text-xs font-semibold text-stark-dark">
                <input type="checkbox" wire:model.live="showBlocks" class="h-4 w-4 rounded-xs border-2 border-stark-dark text-stark-brand focus:ring-stark-dark" />
                <span>Mostrar bloqueos y jornadas</span>
            </label>
        </div>

        {{-- Chips rápidos de profesionales --}}
        <div class="flex flex-wrap items-center gap-2">
            <button
                type="button"
                wire:click="$set('filterProfessionalId', '')"
                class="rounded-sm border-2 px-2.5 py-1 font-display text-xs font-bold transition-colors focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark {{ $filterProfessionalId === '' ? 'border-stark-dark bg-stark-dark text-stark-surface shadow-brutal-sm' : 'border-stark-border bg-stark-surface text-stark-text hover:border-stark-dark' }}"
            >
                Todos ({{ $this->professionals->count() }})
            </button>

            @foreach ($this->professionals as $prof)
                @php
                    $tone = $board['professionalTones'][$prof->id] ?? ['dot' => 'bg-stark-brand'];
                    $selected = (string) $prof->id === $filterProfessionalId;
                @endphp
                <button
                    type="button"
                    wire:key="chip-prof-{{ $prof->id }}"
                    wire:click="$set('filterProfessionalId', '{{ $selected ? '' : $prof->id }}')"
                    class="inline-flex items-center gap-1.5 rounded-sm border-2 px-2.5 py-1 font-display text-xs font-bold transition-colors focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark {{ $selected ? 'border-stark-dark bg-stark-surface2 shadow-brutal-sm' : 'border-stark-border bg-stark-surface hover:border-stark-dark' }}"
                >
                    <span class="h-2.5 w-2.5 rounded-xs border border-stark-dark {{ $tone['dot'] }}"></span>
                    <span>{{ $prof->user?->name ?? 'Profesional' }}</span>
                    @if ($prof->isVisitingSpecialist())
                        <span class="font-mono text-[11px] text-stark-alt">(Visitante)</span>
                    @endif
                </button>
            @endforeach
        </div>
    </x-stark-card>

    {{-- Área principal de vistas --}}
    @php
        $schedulerConfig = [
            'gridStartHour' => $settings->grid_start_hour,
            'gridEndHour' => $settings->grid_end_hour,
            'slotInterval' => $settings->slot_interval_minutes,
            'canReschedule' => $canReschedule,
            'appointmentsIndex' => $board['appointmentsIndex'],
            'busyIndex' => $board['busyIndex'],
            'businessHours' => $settings->business_hours,
            'autoMobileSwitch' => ! $hasExplicitUrlView && $view === 'calendar' && $period === 'week',
        ];
        $schedulerKey = 'agenda-board-'.md5((string) json_encode([
            $view,
            $period,
            $selectedDate,
            $schedulerConfig,
        ]));
    @endphp
    <div
        wire:key="{{ $schedulerKey }}"
        x-data="agendaScheduler(@js($schedulerConfig))"
    >
        @if ($view === 'calendar')
            @if ($period === 'day')
                @include('partials.agenda.calendar-day', [
                    'board' => $board,
                    'settings' => $settings,
                    'tz' => $tz,
                    'canBook' => $canBook,
                    'canReschedule' => $canReschedule,
                ])
            @elseif ($period === 'month')
                @include('partials.agenda.calendar-month', [
                    'board' => $board,
                    'settings' => $settings,
                    'tz' => $tz,
                    'appointments' => $this->appointments,
                ])
            @else
                @include('partials.agenda.calendar-week', [
                    'board' => $board,
                    'settings' => $settings,
                    'tz' => $tz,
                    'canBook' => $canBook,
                    'canReschedule' => $canReschedule,
                ])
            @endif
        @elseif ($view === 'professional')
            @include('partials.agenda.by-professional', [
                'board' => $board,
                'settings' => $settings,
                'tz' => $tz,
                'professionals' => $this->filteredProfessionals,
                'canBook' => $canBook,
                'canReschedule' => $canReschedule,
            ])
        @elseif ($view === 'timeline')
            @include('partials.agenda.timeline', [
                'board' => $board,
                'tz' => $tz,
                'appointments' => $this->appointments,
            ])
        @else
            @include('partials.agenda.list', [
                'board' => $board,
                'tz' => $tz,
                'listAppointments' => $this->listAppointments,
            ])
        @endif
    </div>

    {{-- Bloque inferior: Google Calendar OAuth2 + Jornadas de visitantes --}}
    <div class="grid gap-5 lg:grid-cols-2">
        @if ($this->googleCalendarEnabled && $this->ownProfessional)
            @php
                $calendarSync = $this->ownCalendarSync;
            @endphp
            <x-stark-card>
                <x-slot:header>
                    <div class="flex items-center justify-between">
                        <span class="font-display text-sm font-bold">Google Calendar (OAuth2)</span>
                        @php
                            $isLinked = $calendarSync && $calendarSync->google_account_email && $calendarSync->refresh_token_encrypted;
                            $syncBadgeVariant = $calendarSync && $calendarSync->canSync() ? 'success' : ($isLinked ? 'warning' : 'neutral');
                            $syncBadgeLabel = $calendarSync && $calendarSync->canSync() ? 'Conectado' : ($isLinked ? 'Pausado' : 'Sin vincular');
                        @endphp
                        <x-status-badge :variant="$syncBadgeVariant">
                            {{ $syncBadgeLabel }}
                        </x-status-badge>
                    </div>
                </x-slot:header>

                <div class="space-y-3 text-xs text-stark-text">
                    @if ($calendarSync && $calendarSync->google_account_email && $calendarSync->refresh_token_encrypted)
                        <p class="font-semibold text-stark-dark">
                            Cuenta vinculada: <span class="font-mono">{{ $calendarSync->google_account_email }}</span>
                        </p>
                        <p class="text-stark-muted">
                            Privacidad Ley 1581 activa: solo se envía código de cita, horario y consultorio (cero PHI).
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <x-stark-button type="button" variant="secondary" size="sm" wire:click="toggleCalendarSync">
                                {{ $calendarSync->sync_enabled ? 'Pausar sync' : 'Reanudar sync' }}
                            </x-stark-button>
                            <x-stark-button type="button" variant="danger" size="sm" wire:click="disconnectGoogleCalendar">
                                Desvincular
                            </x-stark-button>
                        </div>
                    @else
                        <p class="text-stark-muted">
                            Conecta tu Gmail para sincronizar bloqueos y citas sin exponer nombres, cédulas ni diagnósticos de pacientes.
                        </p>
                        <x-stark-button :href="route('integrations.google-calendar.redirect')" variant="brand" size="sm">
                            Conectar Google Calendar
                        </x-stark-button>
                    @endif
                </div>
            </x-stark-card>
        @endif

        @if ($this->visitingSpecialistsEnabled)
        <x-stark-card>
            <x-slot:header>
                <div class="flex items-center justify-between">
                    <span class="font-display text-sm font-bold">Jornadas de visitantes disponibles</span>
                    <x-stark-button :href="route('professionals.index', ['tab' => 'jornadas'])" variant="white" size="sm" wire:navigate>
                        Gestionar jornadas
                    </x-stark-button>
                </div>
            </x-slot:header>

            <div class="grid gap-3 sm:grid-cols-2">
                @forelse ($this->visitSchedules as $schedule)
                    @php
                        $occupied = (int) ($schedule->active_appointments_count ?? 0);
                        $remaining = max(0, $schedule->max_slots - $occupied);
                    @endphp
                    <div wire:key="sidebar-visit-{{ $schedule->id }}" class="rounded-[6px] border-2 border-stark-dark bg-stark-alt-bg/50 p-3 schedule-stripes">
                        <div class="flex items-center justify-between gap-2">
                            <p class="font-display text-sm font-bold text-stark-dark">
                                {{ $schedule->professional?->user?->name ?? 'Especialista' }}
                            </p>
                            <x-status-badge :variant="$schedule->status->badgeVariant()">
                                {{ $schedule->status->label() }}
                            </x-status-badge>
                        </div>
                        <p class="mt-1 text-xs text-stark-muted">{{ $schedule->professional?->specialty }}</p>
                        <p class="mt-1 font-mono text-xs tabular-nums text-stark-text">
                            {{ $schedule->start_date->toDateString() }} · {{ $remaining }} / {{ $schedule->max_slots }} cupos
                        </p>
                    </div>
                @empty
                    <p class="text-sm text-stark-muted">No hay jornadas publicadas actualmente.</p>
                @endforelse
            </div>
        </x-stark-card>
        @endif
    </div>

    {{-- Drawer lateral de detalle y reprogramación --}}
    @include('partials.agenda.detail-drawer', [
        'selectedAppointment' => $this->selectedAppointment,
        'tz' => $tz,
        'showRescheduleEditor' => $showRescheduleEditor,
        'rescheduleNotice' => $rescheduleNotice,
    ])
</section>
