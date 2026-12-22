<section class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            {{-- unslop-anything-ignore heavy-weight --}}
            <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">Agenda clínica</h1>
            <p class="mt-1 text-sm text-stark-muted">
                Programación de consultorios, especialistas visitantes y sincronización privada con Google Calendar
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <x-stark-input
                name="selectedDate"
                type="date"
                wire:model.live="selectedDate"
                aria-label="Fecha de agenda"
            />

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
                    <x-stark-select name="patient_id" wire:model="patient_id" label="Paciente" required>
                        <option value="">Seleccione un paciente</option>
                        @foreach ($this->patients as $patient)
                            <option value="{{ $patient->id }}">
                                {{ $patient->document_type->value }} {{ $patient->document_number_encrypted }} · {{ $patient->full_name_encrypted }}
                            </option>
                        @endforeach
                    </x-stark-select>

                    <x-stark-select name="professional_id" wire:model="professional_id" label="Profesional" required>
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
                                {{ $schedule->professional?->user?->name }} · {{ $schedule->start_date->toDateString() }} ({{ $schedule->remainingSlots() }} cupos)
                            </option>
                        @endforeach
                    </x-stark-select>

                    <x-stark-input name="starts_at" type="datetime-local" wire:model="starts_at" label="Inicio (hora local)" required />
                    <x-stark-input name="ends_at" type="datetime-local" wire:model="ends_at" label="Fin (hora local)" required />
                    <x-stark-input name="copay_amount" type="number" step="100" min="0" wire:model="copay_amount" label="Copago / Cuota moderadora (COP)" />
                    <x-stark-input name="consulting_room" wire:model="consulting_room" label="Consultorio" placeholder="Consultorio 101" />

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

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <x-stark-card contentClass="p-0">
                <x-slot:header>
                    <div class="flex items-center justify-between">
                        <span class="font-display text-sm font-bold">Citas del {{ $selectedDate }}</span>
                        <span class="font-mono text-xs tabular-nums text-stark-border">{{ $this->appointments->count() }} programadas</span>
                    </div>
                </x-slot:header>

                <div class="divide-y-2 divide-stark-border">
                    @forelse ($this->appointments as $appointment)
                        @php
                            $isVisiting = $appointment->professional?->isVisitingSpecialist() ?? false;
                            $localStart = $appointment->starts_at->setTimezone($this->displayTimezone());
                            $localEnd = $appointment->ends_at->setTimezone($this->displayTimezone());
                        @endphp
                        <div
                            wire:key="appt-{{ $appointment->id }}"
                            class="flex flex-col justify-between gap-3 p-4 sm:flex-row sm:items-center {{ $isVisiting ? 'border-s-4 border-s-stark-alt bg-stark-alt-bg/50 schedule-stripes' : 'bg-stark-surface' }}"
                        >
                            <div class="space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-xs font-bold tabular-nums text-stark-dark">
                                        {{ $localStart->format('H:i') }} - {{ $localEnd->format('H:i') }}
                                    </span>
                                    <span class="font-mono text-xs text-stark-muted">{{ $appointment->appointment_code }}</span>
                                    <x-status-badge :variant="$appointment->status->badgeVariant()">
                                        {{ $appointment->status->label() }}
                                    </x-status-badge>
                                    @if ($isVisiting)
                                        <x-status-badge variant="alt">Visitante</x-status-badge>
                                    @endif
                                </div>

                                <p class="font-display text-sm font-bold text-stark-dark">
                                    {{ $appointment->patient?->full_name_encrypted ?? 'Paciente' }}
                                </p>

                                <p class="text-xs text-stark-muted">
                                    {{ $appointment->professional?->user?->name ?? 'Profesional' }} ({{ $appointment->professional?->specialty }})
                                    @if ($appointment->consulting_room)
                                        <span class="mx-1 text-stark-border">/</span>
                                        {{ $appointment->consulting_room }}
                                    @endif
                                </p>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                @if ($appointment->google_event_id)
                                    <x-status-badge variant="info">Gmail Sync</x-status-badge>
                                @endif

                                @can('create', \App\Models\ClinicalEncounter::class)
                                    @if ($appointment->status !== \App\Enums\AppointmentStatus::Cancelled)
                                        <x-stark-button
                                            variant="brand"
                                            size="sm"
                                            wire:click="openClinicalEncounter({{ $appointment->id }})"
                                            data-test="open-hce-from-appointment-{{ $appointment->id }}"
                                        >
                                            Atender (HCE)
                                        </x-stark-button>
                                    @endif
                                @endcan

                                @can('update', $appointment)
                                    @if ((float) $appointment->copay_amount > 0.0 && $appointment->status !== \App\Enums\AppointmentStatus::Cancelled && $this->erpConnection?->canDispatch())
                                        <x-stark-button
                                            variant="accent"
                                            size="sm"
                                            wire:click="collectCopayToFluvia({{ $appointment->id }}, 'efectivo')"
                                            data-test="collect-fluvia-{{ $appointment->id }}"
                                        >
                                            Cobrar COP {{ number_format((float) $appointment->copay_amount, 0, ',', '.') }}
                                        </x-stark-button>
                                    @endif

                                    @if ($appointment->status === \App\Enums\AppointmentStatus::Scheduled)
                                        <x-stark-button
                                            variant="secondary"
                                            size="sm"
                                            wire:click="updateStatus({{ $appointment->id }}, 'confirmed')"
                                        >
                                            Confirmar
                                        </x-stark-button>
                                    @endif

                                    @if ($appointment->status !== \App\Enums\AppointmentStatus::Cancelled && $appointment->status !== \App\Enums\AppointmentStatus::Completed)
                                        <x-stark-button
                                            variant="danger"
                                            size="sm"
                                            wire:click="updateStatus({{ $appointment->id }}, 'cancelled')"
                                        >
                                            Cancelar
                                        </x-stark-button>
                                    @endif
                                @endcan
                            </div>
                        </div>
                    @empty
                        <div class="p-8 text-center text-sm text-stark-muted">
                            No hay citas agendadas para la fecha seleccionada.
                        </div>
                    @endforelse
                </div>
            </x-stark-card>
        </div>

        <div class="space-y-4">
            @if ($this->ownProfessional)
                @php
                    $calendarSync = $this->ownCalendarSync;
                @endphp
                <x-stark-card>
                    <x-slot:header>
                        <div class="flex items-center justify-between">
                            <span class="font-display text-sm font-bold">Google Calendar (OAuth2)</span>
                            <x-status-badge :variant="$calendarSync && $calendarSync->canSync() ? 'success' : 'neutral'">
                                {{ $calendarSync && $calendarSync->canSync() ? 'Conectado' : 'Sin vincular' }}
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

            <x-stark-card>
                <x-slot:header>
                    <span class="font-display text-sm font-bold">Jornadas de visitantes disponibles</span>
                </x-slot:header>

                <div class="space-y-3">
                    @forelse ($this->visitSchedules as $schedule)
                        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-alt-bg/50 p-3 schedule-stripes">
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
                                {{ $schedule->start_date->toDateString() }} · {{ $schedule->remainingSlots() }} / {{ $schedule->max_slots }} cupos
                            </p>
                        </div>
                    @empty
                        <p class="text-sm text-stark-muted">No hay jornadas publicadas actualmente.</p>
                    @endforelse
                </div>
            </x-stark-card>
        </div>
    </div>
</section>
