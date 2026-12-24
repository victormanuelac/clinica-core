@if ($selectedAppointment)
    @php
        $localStart = $selectedAppointment->starts_at->setTimezone($tz);
        $localEnd = $selectedAppointment->ends_at->setTimezone($tz);
        $patientAllergies = $selectedAppointment->patient?->allergies_encrypted;
        $isVisiting = $selectedAppointment->professional?->isVisitingSpecialist() ?? false;
    @endphp
    <div
        x-data
        x-on:keydown.escape.window="$wire.closeDetail()"
        class="fixed inset-0 z-50 flex justify-end bg-stark-dark/55"
        role="dialog"
        aria-modal="true"
        aria-labelledby="agenda-drawer-title"
    >
        <div
            class="flex h-full w-full max-w-lg flex-col border-l-[2.5px] border-stark-dark bg-stark-surface shadow-brutal-lg"
        >
            {{-- Encabezado oscuro del panel --}}
            <div class="flex items-center justify-between gap-4 border-b-[2.5px] border-stark-dark bg-stark-dark px-5 py-4 text-stark-surface">
                <div>
                    <p class="font-mono text-xs tabular-nums text-stark-border">{{ $selectedAppointment->appointment_code }}</p>
                    <h2 id="agenda-drawer-title" class="font-display text-lg font-bold">
                        {{ $selectedAppointment->patient?->full_name_encrypted ?? 'Paciente' }}
                    </h2>
                </div>
                <button
                    type="button"
                    wire:click="closeDetail"
                    aria-label="Cerrar panel de cita"
                    class="rounded-sm p-1.5 text-stark-surface/80 transition-colors hover:bg-stark-surface/15 hover:text-stark-surface focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-surface"
                >
                    <flux:icon.x-mark class="size-5" />
                </button>
            </div>

            {{-- Contenido desplazable --}}
            <div class="flex-1 space-y-5 overflow-y-auto p-5">
                @if (filled($patientAllergies))
                    <div class="rounded-[6px] border-2 border-stark-dark bg-stark-danger-bg px-4 py-3 text-xs font-bold text-stark-danger shadow-brutal-sm">
                        Alerta de alergias: {{ $patientAllergies }}
                    </div>
                @endif

                <div class="flex flex-wrap items-center gap-2">
                    <x-status-badge :variant="$selectedAppointment->status->badgeVariant()">
                        {{ $selectedAppointment->status->label() }}
                    </x-status-badge>
                    @if ($isVisiting)
                        <x-status-badge variant="alt">Especialista visitante</x-status-badge>
                    @endif
                    @if ($selectedAppointment->google_event_id)
                        <x-status-badge variant="info">Sincronizada Gmail (sin PHI)</x-status-badge>
                    @endif
                </div>

                <dl class="grid grid-cols-2 gap-3 rounded-[6px] border-2 border-stark-border bg-stark-bg p-4 text-xs">
                    <div>
                        <dt class="text-stark-muted">Fecha y hora</dt>
                        <dd class="mt-0.5 font-mono font-bold tabular-nums text-stark-dark">
                            {{ $localStart->format('Y-m-d') }} · {{ $localStart->format('H:i') }} - {{ $localEnd->format('H:i') }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-stark-muted">Consultorio</dt>
                        <dd class="mt-0.5 font-semibold text-stark-dark">
                            {{ $selectedAppointment->consulting_room ?? 'Por asignar' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-stark-muted">Profesional</dt>
                        <dd class="mt-0.5 font-semibold text-stark-dark">
                            {{ $selectedAppointment->professional?->user?->name ?? 'Profesional' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-stark-muted">Especialidad</dt>
                        <dd class="mt-0.5 text-stark-text">
                            {{ $selectedAppointment->professional?->specialty ?? 'General' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-stark-muted">Documento</dt>
                        <dd class="mt-0.5 font-mono tabular-nums text-stark-dark">
                            {{ $selectedAppointment->patient?->document_type->value ?? '' }} {{ $selectedAppointment->patient?->document_number_encrypted ?? 'N/D' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-stark-muted">Copago</dt>
                        <dd class="mt-0.5 font-mono font-bold tabular-nums text-stark-dark">
                            COP {{ number_format((float) $selectedAppointment->copay_amount, 0, ',', '.') }}
                        </dd>
                    </div>
                </dl>

                {{-- Reprogramación accesible (también rellenada por arrastrar y soltar) --}}
                @can('reschedule', $selectedAppointment)
                    @if (! in_array($selectedAppointment->status, [\App\Enums\AppointmentStatus::Completed, \App\Enums\AppointmentStatus::Cancelled], true))
                        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface2 p-4">
                            <div class="flex items-center justify-between gap-2">
                                <h3 class="font-display text-sm font-bold text-stark-dark">Reprogramar horario</h3>
                                @if (! $showRescheduleEditor)
                                    <x-stark-button
                                        type="button"
                                        variant="white"
                                        size="sm"
                                        wire:click="$set('showRescheduleEditor', true)"
                                    >
                                        Editar horario
                                    </x-stark-button>
                                @endif
                            </div>

                            @if ($showRescheduleEditor)
                                @if ($rescheduleNotice !== '')
                                    <div role="status" class="mt-3 rounded-sm border-2 border-stark-dark bg-stark-accent-bg px-3 py-2 text-xs font-semibold text-stark-dark">
                                        {{ $rescheduleNotice }}
                                    </div>
                                @endif

                                <form wire:submit="confirmReschedule" class="mt-3 grid gap-3 sm:grid-cols-2">
                                    <x-stark-input
                                        name="rescheduleDate"
                                        type="date"
                                        wire:model="rescheduleDate"
                                        label="Fecha"
                                        required
                                    />
                                    @if ($this->consultingRooms->isNotEmpty())
                                        @php
                                            $drawerRoomNames = $this->consultingRooms->pluck('name')->all();
                                        @endphp
                                        <x-stark-select name="rescheduleConsultingRoom" wire:model="rescheduleConsultingRoom" label="Consultorio">
                                            <option value="">Sin consultorio específico</option>
                                            @foreach ($this->consultingRooms as $room)
                                                <option value="{{ $room->name }}">{{ $room->name }} ({{ $room->code }})</option>
                                            @endforeach
                                            @if ($rescheduleConsultingRoom !== '' && ! in_array($rescheduleConsultingRoom, $drawerRoomNames, true))
                                                <option value="{{ $rescheduleConsultingRoom }}">{{ $rescheduleConsultingRoom }}</option>
                                            @endif
                                        </x-stark-select>
                                    @else
                                        <x-stark-input
                                            name="rescheduleConsultingRoom"
                                            wire:model="rescheduleConsultingRoom"
                                            label="Consultorio"
                                        />
                                    @endif
                                    <x-stark-input
                                        name="rescheduleStartTime"
                                        type="time"
                                        wire:model="rescheduleStartTime"
                                        label="Inicio"
                                        required
                                    />
                                    <x-stark-input
                                        name="rescheduleEndTime"
                                        type="time"
                                        wire:model="rescheduleEndTime"
                                        label="Fin"
                                        required
                                    />

                                    <div class="sm:col-span-2">
                                        <x-stark-select name="rescheduleProfessionalId" wire:model="rescheduleProfessionalId" label="Profesional">
                                            @foreach ($this->professionals as $prof)
                                                <option value="{{ $prof->id }}">
                                                    {{ $prof->user?->name ?? 'Profesional' }} ({{ $prof->specialty }})
                                                </option>
                                            @endforeach
                                        </x-stark-select>
                                    </div>

                                    <div class="flex justify-end gap-2 sm:col-span-2">
                                        <x-stark-button type="button" variant="white" size="sm" wire:click="$set('showRescheduleEditor', false)">
                                            Descartar
                                        </x-stark-button>
                                        <x-stark-button type="submit" variant="brand" size="sm" data-test="confirm-reschedule-button">
                                            Confirmar reprogramación
                                        </x-stark-button>
                                    </div>
                                </form>
                            @endif
                        </div>
                    @endif
                @endcan

                {{-- Acciones de estado y atención --}}
                <div class="space-y-3 border-t-2 border-stark-border pt-4">
                    <h3 class="font-display text-sm font-bold text-stark-dark">Acciones clínicas y administrativas</h3>

                    <div class="flex flex-wrap gap-2">
                        @can('create', \App\Models\ClinicalEncounter::class)
                            @if ($selectedAppointment->status !== \App\Enums\AppointmentStatus::Cancelled)
                                <x-stark-button
                                    type="button"
                                    variant="brand"
                                    size="sm"
                                    wire:click="openClinicalEncounter({{ $selectedAppointment->id }})"
                                    data-test="drawer-open-hce-{{ $selectedAppointment->id }}"
                                >
                                    Atender (HCE)
                                </x-stark-button>
                            @endif
                        @endcan

                        @can('update', $selectedAppointment)
                            @if ((float) $selectedAppointment->copay_amount > 0.0 && $selectedAppointment->status !== \App\Enums\AppointmentStatus::Cancelled && $this->erpConnection?->canDispatch())
                                <div class="flex flex-wrap items-center gap-2">
                                    <label for="copay-method-drawer" class="sr-only">Medio de pago del recaudo</label>
                                    <select
                                        id="copay-method-drawer"
                                        wire:model="copayPaymentMethod"
                                        class="rounded-sm border-2 border-stark-dark bg-stark-surface px-2.5 py-1.5 text-xs font-medium text-stark-text focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark"
                                    >
                                        <option value="efectivo">Efectivo</option>
                                        <option value="transferencia">Transferencia bancaria</option>
                                        <option value="nequi">Nequi</option>
                                        <option value="daviplata">Daviplata</option>
                                        <option value="dale">Dale!</option>
                                        <option value="qr">QR</option>
                                        <option value="tarjeta">Tarjeta</option>
                                    </select>
                                    <x-stark-button
                                        type="button"
                                        variant="accent"
                                        size="sm"
                                        wire:click="collectCopayToFluvia({{ $selectedAppointment->id }})"
                                        data-test="drawer-collect-copay-{{ $selectedAppointment->id }}"
                                    >
                                        Cobrar COP {{ number_format((float) $selectedAppointment->copay_amount, 0, ',', '.') }}
                                    </x-stark-button>
                                </div>
                            @endif

                            @if ($selectedAppointment->status === \App\Enums\AppointmentStatus::Scheduled)
                                <x-stark-button
                                    type="button"
                                    variant="secondary"
                                    size="sm"
                                    wire:click="updateStatus({{ $selectedAppointment->id }}, 'confirmed')"
                                >
                                    Confirmar
                                </x-stark-button>
                            @endif
                        @endcan

                        @can('updateClinicalStatus', $selectedAppointment)
                            @if ($selectedAppointment->status !== \App\Enums\AppointmentStatus::Completed && $selectedAppointment->status !== \App\Enums\AppointmentStatus::Cancelled)
                                @if ($selectedAppointment->status !== \App\Enums\AppointmentStatus::Arrived)
                                    <x-stark-button
                                        type="button"
                                        variant="white"
                                        size="sm"
                                        wire:click="updateStatus({{ $selectedAppointment->id }}, 'arrived')"
                                    >
                                        En sala
                                    </x-stark-button>
                                @endif

                                @if ($selectedAppointment->status !== \App\Enums\AppointmentStatus::InProgress)
                                    <x-stark-button
                                        type="button"
                                        variant="white"
                                        size="sm"
                                        wire:click="updateStatus({{ $selectedAppointment->id }}, 'in_progress')"
                                    >
                                        En atención
                                    </x-stark-button>
                                @endif

                                <x-stark-button
                                    type="button"
                                    variant="success"
                                    size="sm"
                                    wire:click="updateStatus({{ $selectedAppointment->id }}, 'completed')"
                                >
                                    Marcar atendida
                                </x-stark-button>

                                @if ($selectedAppointment->status !== \App\Enums\AppointmentStatus::NoShow)
                                    <x-stark-button
                                        type="button"
                                        variant="danger"
                                        size="sm"
                                        wire:click="updateStatus({{ $selectedAppointment->id }}, 'no_show')"
                                        data-test="drawer-mark-noshow-{{ $selectedAppointment->id }}"
                                    >
                                        No asistió
                                    </x-stark-button>
                                @endif
                            @endif
                        @endcan

                        @can('update', $selectedAppointment)
                            @if ($selectedAppointment->status === \App\Enums\AppointmentStatus::NoShow)
                                <x-stark-button
                                    type="button"
                                    variant="white"
                                    size="sm"
                                    wire:click="updateStatus({{ $selectedAppointment->id }}, 'confirmed')"
                                    data-test="drawer-undo-noshow-{{ $selectedAppointment->id }}"
                                >
                                    Deshacer inasistencia
                                </x-stark-button>
                            @endif

                            @if (! in_array($selectedAppointment->status, [\App\Enums\AppointmentStatus::Cancelled, \App\Enums\AppointmentStatus::Completed], true))
                                <x-stark-button
                                    type="button"
                                    variant="danger"
                                    size="sm"
                                    wire:click="updateStatus({{ $selectedAppointment->id }}, 'cancelled')"
                                >
                                    Cancelar cita
                                </x-stark-button>
                            @endif
                        @endcan
                    </div>
                </div>
            </div>
        </div>
    </div>
@endif
