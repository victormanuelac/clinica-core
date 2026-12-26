@php
    $professionals = $this->professionals;
    $schedules = $this->schedules;
    $staffCount = $professionals->filter(fn ($p) => ! $p->isVisitingSpecialist())->count();
    $visitingCount = $professionals->filter(fn ($p) => $p->isVisitingSpecialist())->count();
    $activeSchedulesCount = $schedules->filter(fn ($s) => $s->status->acceptsBookings())->count();
    $isScheduleFormVisible = $usesLegacyScheduleShowForm ? ($showForm || $showScheduleForm) : $showScheduleForm;
@endphp

<section class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            {{-- unslop-anything-ignore heavy-weight --}}
            <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">Médicos y especialistas</h1>
            <p class="mt-1 text-sm text-stark-muted">
                Directorio de médicos de planta y especialistas visitantes, asignación de consultorios, jornadas periódicas y liquidación de honorarios
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            @can('viewAny', \App\Models\ConsultingRoom::class)
                <x-stark-button :href="route('consulting-rooms.index')" variant="white" size="sm" wire:navigate>
                    <flux:icon.building-office-2 class="size-4" />
                    Consultorios
                </x-stark-button>
            @endcan

            @if ($tab === 'directorio')
                @can('create', \App\Models\Professional::class)
                    <x-stark-button
                        variant="brand"
                        wire:click="startCreate"
                        data-test="create-professional"
                    >
                        <flux:icon.plus class="size-4" />
                        Nuevo médico
                    </x-stark-button>
                @endcan
            @else
                @can('create', \App\Models\SpecialistVisitSchedule::class)
                    <x-stark-button
                        variant="brand"
                        wire:click="$toggle('{{ $usesLegacyScheduleShowForm ? 'showForm' : 'showScheduleForm' }}')"
                        data-test="toggle-specialist-schedule-form"
                    >
                        <flux:icon.plus class="size-4" />
                        {{ $isScheduleFormVisible ? 'Cerrar formulario' : 'Programar visita' }}
                    </x-stark-button>
                @endcan
            @endif
        </div>
    </div>

    <x-stark-validation-summary />

    {{-- KPIs unificados --}}
    <div class="grid gap-3 sm:grid-cols-3">
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface px-4 py-3 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-muted">Médicos de planta</p>
            <p class="mt-0.5 font-display text-2xl font-bold tabular-nums text-stark-dark">{{ $staffCount }}</p>
        </div>
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-alt-bg px-4 py-3 shadow-brutal-sm schedule-stripes">
            <p class="text-xs font-medium text-stark-alt">Especialistas visitantes</p>
            <p class="mt-0.5 font-display text-2xl font-bold tabular-nums text-stark-dark">{{ $visitingCount }}</p>
        </div>
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-success-bg px-4 py-3 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-success">Jornadas abiertas de visita</p>
            <p class="mt-0.5 font-display text-2xl font-bold tabular-nums text-stark-dark">{{ $activeSchedulesCount }}</p>
        </div>
    </div>

    {{-- Pestañas del módulo unificado --}}
    <div class="inline-flex w-fit flex-wrap rounded-[6px] border-2 border-stark-dark bg-stark-surface2 p-1 shadow-brutal-sm">
        <button
            type="button"
            wire:click="setTab('directorio')"
            data-test="tab-professionals-directory"
            class="rounded-xs px-4 py-2 font-display text-xs font-bold transition-colors focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark {{ $tab === 'directorio' ? 'bg-stark-dark text-stark-surface' : 'text-stark-text hover:bg-stark-surface' }}"
        >
            Directorio médico y consultorios ({{ $professionals->count() }})
        </button>
        @if ($this->visitingSpecialistsEnabled)
            <button
                type="button"
                wire:click="setTab('jornadas')"
                data-test="tab-visiting-schedules"
                class="rounded-xs px-4 py-2 font-display text-xs font-bold transition-colors focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark {{ $tab === 'jornadas' ? 'bg-stark-alt text-stark-surface' : 'text-stark-text hover:bg-stark-surface' }}"
            >
                Jornadas de visitantes y honorarios ({{ $schedules->count() }})
            </button>
        @endif
    </div>

    {{-- PESTAÑA 1: DIRECTORIO MÉDICO Y CONSULTORIOS --}}
    @if ($tab === 'directorio')
        @if ($showForm)
            @can('create', \App\Models\Professional::class)
                <x-stark-card>
                    <x-slot:header>
                        <div class="flex items-center justify-between">
                            <span class="font-display text-sm font-bold">
                                {{ $editingId ? 'Editar profesional médico' : 'Registrar nuevo médico o especialista visitante' }}
                            </span>
                            <x-status-badge :variant="$contract_type === 'visiting_specialist' ? 'alt' : 'info'">
                                {{ $contract_type === 'visiting_specialist' ? 'Visitante recurrente' : 'Planta IPS' }}
                            </x-status-badge>
                        </div>
                    </x-slot:header>

                    <form wire:submit="saveProfessional" class="space-y-5">
                        @if (! $editingId)
                            <div class="flex flex-wrap items-center gap-3 rounded-[6px] border-2 border-stark-border bg-stark-bg p-3">
                                <span class="font-display text-xs font-bold text-stark-dark">Cuenta de usuario:</span>
                                <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-semibold text-stark-dark">
                                    <input type="radio" wire:model.live="user_mode" value="new" class="h-4 w-4 border-2 border-stark-dark text-stark-brand" />
                                    <span>Crear nuevo usuario clínico</span>
                                </label>
                                <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-semibold text-stark-dark">
                                    <input type="radio" wire:model.live="user_mode" value="existing" class="h-4 w-4 border-2 border-stark-dark text-stark-brand" />
                                    <span>Vincular usuario de esta clínica</span>
                                </label>
                                @if ($this->visitingSpecialistsEnabled)
                                    <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-semibold text-stark-dark">
                                        <input type="radio" wire:model.live="user_mode" value="existing_email" class="h-4 w-4 border-2 border-stark-dark text-stark-brand" />
                                        <span>Vincular especialista visitante de otra clínica (por correo)</span>
                                    </label>
                                @endif
                            </div>
                        @endif

                        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            @if ($editingId || $user_mode === 'new')
                                <x-stark-input name="name" wire:model="name" label="Nombre completo del médico" placeholder="Dra. Laura Gómez" required />

                                @if (! $editingId)
                                    <x-stark-input name="email" type="email" wire:model="email" label="Correo institucional" placeholder="laura.gomez@clinica.local" required />
                                    <x-stark-input name="password" type="password" wire:model="password" label="Contraseña temporal" placeholder="Mínimo 8 caracteres" required />
                                @else
                                    <x-stark-input name="email" type="email" :value="$email" label="Correo vinculado" disabled />
                                @endif
                            @elseif ($user_mode === 'existing_email' && $this->visitingSpecialistsEnabled)
                                <div class="sm:col-span-2">
                                    <x-stark-input name="email" type="email" wire:model="email" label="Correo del especialista visitante activo" placeholder="especialista@otra-clinica.co" required />
                                </div>
                            @else
                                <div class="sm:col-span-2">
                                    <x-stark-select name="user_id" wire:model="user_id" label="Usuario existente de la clínica" required>
                                        <option value="">Seleccione un usuario disponible</option>
                                        @foreach ($this->availableTenantUsers as $tenantUser)
                                            <option value="{{ $tenantUser->id }}">
                                                {{ $tenantUser->name }} ({{ $tenantUser->email }})
                                            </option>
                                        @endforeach
                                    </x-stark-select>
                                </div>
                            @endif

                            <x-stark-select name="professional_document_type" wire:model="professional_document_type" label="Tipo de documento" required>
                                @foreach (\App\Support\Rips\RipsReference::table('professional_document_types') as $docType)
                                    <option value="{{ $docType }}">{{ $docType }}</option>
                                @endforeach
                            </x-stark-select>
                            <x-stark-input name="professional_document_number" wire:model="professional_document_number" label="Documento de identidad (exigido por RIPS)" placeholder="1144000111" />

                            <x-stark-input name="rethus_number" wire:model="rethus_number" label="Número RETHUS" placeholder="RETHUS-2026-1045" required />
                            <x-stark-input name="specialty" wire:model="specialty" label="Especialidad médica" placeholder="Cardiología / Medicina General" required />

                            <x-stark-select name="service_code" wire:model="service_code" label="Servicio habilitado REPS (exigido por RIPS)">
                                <option value="">Seleccione el servicio</option>
                                @foreach (\App\Support\Rips\RipsReference::options('services') as $code => $name)
                                    <option value="{{ $code }}">{{ $code }} · {{ $name }}</option>
                                @endforeach
                            </x-stark-select>

                            <x-stark-select name="contract_type" wire:model.live="contract_type" label="Tipo de vinculación" required>
                                @foreach (\App\Enums\ProfessionalContractType::cases() as $typeCase)
                                    <option value="{{ $typeCase->value }}">{{ $typeCase->label() }}</option>
                                @endforeach
                            </x-stark-select>

                            <x-stark-input name="fee_percentage" type="number" step="0.01" min="0" max="100" wire:model="fee_percentage" label="% Honorarios (opcional)" placeholder="65.00" />
                            <x-stark-input name="fixed_visit_fee" type="number" step="1000" min="0" wire:model="fixed_visit_fee" label="Tarifa fija por jornada COP (opcional)" placeholder="450000" />

                            <div class="flex items-end">
                                <label class="flex w-full items-center gap-2 rounded-[6px] border-2 border-stark-border bg-stark-bg px-3 py-2.5 text-xs font-semibold text-stark-dark">
                                    <input type="checkbox" wire:model="is_active" class="h-4 w-4 rounded-xs border-2 border-stark-dark text-stark-brand" />
                                    <span>Profesional activo en agenda</span>
                                </label>
                            </div>
                        </div>

                        <div class="grid gap-4 border-t-2 border-stark-border pt-4 lg:grid-cols-3">
                            <div class="space-y-2 lg:col-span-2">
                                <p class="font-display text-xs font-bold text-stark-dark">Consultorios asignados</p>
                                <div class="grid gap-2 sm:grid-cols-2">
                                    @forelse ($this->availableRooms as $room)
                                        <label
                                            wire:key="prof-room-check-{{ $room->id }}"
                                            class="flex cursor-pointer items-center justify-between gap-2 rounded-[6px] border-2 border-stark-border bg-stark-surface px-3 py-2 text-xs transition-colors hover:border-stark-dark"
                                        >
                                            <span class="flex items-center gap-2">
                                                <input
                                                    type="checkbox"
                                                    value="{{ $room->id }}"
                                                    wire:model="consulting_room_ids"
                                                    class="h-4 w-4 rounded-xs border-2 border-stark-dark text-stark-brand"
                                                />
                                                <span>
                                                    <strong class="block font-display text-stark-dark">{{ $room->name }}</strong>
                                                    <span class="font-mono text-[11px] text-stark-muted">{{ $room->code }}</span>
                                                </span>
                                            </span>
                                            @if ($room->floor_or_wing)
                                                <span class="text-[11px] text-stark-muted">{{ $room->floor_or_wing }}</span>
                                            @endif
                                        </label>
                                    @empty
                                        <p class="text-xs text-stark-muted">
                                            No hay consultorios creados aún. Puedes crearlos en el módulo Consultorios.
                                        </p>
                                    @endforelse
                                </div>
                            </div>

                            <div>
                                <x-stark-select name="primary_consulting_room_id" wire:model="primary_consulting_room_id" label="Consultorio principal">
                                    <option value="">Sin consultorio principal fijo</option>
                                    @foreach ($this->availableRooms as $room)
                                        <option value="{{ $room->id }}">{{ $room->name }} ({{ $room->code }})</option>
                                    @endforeach
                                </x-stark-select>
                            </div>
                        </div>

                        <div class="flex justify-end gap-3 border-t-2 border-stark-border pt-4">
                            <x-stark-button type="button" variant="white" wire:click="$set('showForm', false)">
                                Cancelar
                            </x-stark-button>
                            <x-stark-button type="submit" variant="brand" data-test="submit-professional">
                                {{ $editingId ? 'Guardar cambios' : 'Registrar médico' }}
                            </x-stark-button>
                        </div>
                    </form>
                </x-stark-card>
            @endcan
        @endif

        <x-stark-card contentClass="p-4 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="w-full sm:w-72">
                    <x-stark-search name="search" wire:model.live.debounce.250ms="search" placeholder="Nombre, RETHUS, especialidad o consultorio..." aria-label="Buscar médicos" />
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    @foreach (['' => 'Todos', 'staff' => 'Planta', 'visiting_specialist' => 'Especialistas visitantes'] as $key => $label)
                        <button
                            type="button"
                            wire:key="prof-filter-{{ $key !== '' ? $key : 'all' }}"
                            wire:click="$set('contractFilter', '{{ $key }}')"
                            class="rounded-sm border-2 px-3 py-1.5 font-display text-xs font-bold transition-colors focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark {{ $contractFilter === $key ? 'border-stark-dark bg-stark-dark text-stark-surface shadow-brutal-sm' : 'border-stark-border bg-stark-surface text-stark-text hover:border-stark-dark' }}"
                        >
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
            </div>

            <div class="fluvia-cards-wrap overflow-x-auto">
                <table data-fluvia-cards="1" class="w-full border-collapse text-left text-xs">
                    <thead class="border-b-2 border-stark-dark bg-stark-surface2">
                        <tr>
                            <th class="px-4 py-3 font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">Médico / RETHUS</th>
                            <th class="px-4 py-3 font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">Especialidad / Tipo</th>
                            <th class="px-4 py-3 font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">Consultorios asignados</th>
                            <th class="px-4 py-3 font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">Honorarios</th>
                            <th class="px-4 py-3 font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">Estado</th>
                            <th class="px-4 py-3 text-right font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stark-border bg-stark-surface">
                        @forelse ($professionals as $prof)
                            @php
                                $isVisiting = $prof->isVisitingSpecialist();
                            @endphp
                            <tr
                                wire:key="prof-row-{{ $prof->id }}"
                                class="transition-colors hover:bg-stark-surface2/60 {{ $isVisiting ? 'bg-stark-alt-bg/30 schedule-stripes' : '' }}"
                            >
                                <td class="px-4 py-3">
                                    <p class="font-display text-sm font-bold text-stark-dark">{{ $prof->user?->name ?? 'Profesional' }}</p>
                                    <p class="font-mono text-[11px] text-stark-muted">{{ $prof->rethus_number }} · {{ $prof->user?->email ?? '' }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-semibold text-stark-dark">{{ $prof->specialty }}</p>
                                    <div class="mt-1">
                                        <x-status-badge :variant="$isVisiting ? 'alt' : 'neutral'">
                                            {{ $prof->contract_type->label() }}
                                        </x-status-badge>
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap gap-1.5">
                                        @forelse ($prof->consultingRooms as $room)
                                            <span
                                                wire:key="prof-{{ $prof->id }}-room-{{ $room->id }}"
                                                class="inline-flex items-center gap-1 rounded-xs border border-stark-dark bg-stark-surface2 px-2 py-0.5 text-[11px] font-semibold text-stark-dark"
                                            >
                                                <span>{{ $room->name }}</span>
                                                @if ((bool) ($room->pivot->is_primary ?? false))
                                                    <span class="font-mono text-[11px] font-bold text-stark-brand">(Principal)</span>
                                                @endif
                                            </span>
                                        @empty
                                            <span class="text-stark-muted">Sin asignar</span>
                                        @endforelse
                                    </div>
                                </td>
                                <td class="px-4 py-3 font-mono tabular-nums text-stark-dark">
                                    @if ($prof->fee_percentage !== null)
                                        <p>{{ number_format((float) $prof->fee_percentage, 1) }}%</p>
                                    @endif
                                    @if ($prof->fixed_visit_fee !== null)
                                        <p>COP {{ number_format((float) $prof->fixed_visit_fee, 0, ',', '.') }}</p>
                                    @endif
                                    @if ($prof->fee_percentage === null && $prof->fixed_visit_fee === null)
                                        <span class="text-stark-muted">Nómina / Planta</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <x-status-badge :variant="$prof->is_active ? 'success' : 'danger'">
                                        {{ $prof->is_active ? 'Activo' : 'Inactivo' }}
                                    </x-status-badge>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div class="flex flex-wrap justify-end gap-2">
                                        @if ($isVisiting && $prof->is_active)
                                            @can('create', \App\Models\SpecialistVisitSchedule::class)
                                                <x-stark-button
                                                    type="button"
                                                    variant="secondary"
                                                    size="sm"
                                                    wire:click="scheduleVisitFor({{ $prof->id }})"
                                                    data-test="schedule-visit-for-{{ $prof->id }}"
                                                >
                                                    Programar visita
                                                </x-stark-button>
                                            @endcan
                                        @endif

                                        @can('update', $prof)
                                            <x-stark-button
                                                type="button"
                                                variant="white"
                                                size="sm"
                                                wire:click="startEdit({{ $prof->id }})"
                                                data-test="edit-professional-{{ $prof->id }}"
                                            >
                                                Editar
                                            </x-stark-button>
                                            <x-stark-button
                                                type="button"
                                                :variant="$prof->is_active ? 'danger' : 'secondary'"
                                                size="sm"
                                                wire:click="toggleStatus({{ $prof->id }})"
                                            >
                                                {{ $prof->is_active ? 'Inactivar' : 'Activar' }}
                                            </x-stark-button>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-sm text-stark-muted">
                                    No hay profesionales registrados que coincidan con el filtro.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-stark-card>
    @else
        {{-- PESTAÑA 2: JORNADAS DE ESPECIALISTAS VISITANTES Y LIQUIDACIÓN FLUVIA --}}
        @if ($isScheduleFormVisible)
            @can('create', \App\Models\SpecialistVisitSchedule::class)
                <x-stark-card>
                    <x-slot:header>
                        <div class="flex items-center justify-between">
                            <span class="font-display text-sm font-bold">Nueva jornada de especialista visitante</span>
                            <x-status-badge variant="alt">Visitante recurrente</x-status-badge>
                        </div>
                    </x-slot:header>

                    <form wire:submit="saveSchedule" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <x-stark-select name="professional_id" wire:model.live="professional_id" label="Especialista visitante" required>
                            <option value="">Seleccione un especialista</option>
                            @foreach ($this->visitingProfessionals as $professional)
                                <option value="{{ $professional->id }}">
                                    {{ $professional->user?->name ?? 'Especialista' }} ({{ $professional->specialty }})
                                </option>
                            @endforeach
                        </x-stark-select>

                        <x-stark-select name="recurrence_preset" wire:model="recurrence_preset" label="Patrón de recurrencia" required>
                            <option value="first_third_friday">1er y 3er viernes del mes</option>
                            <option value="last_saturday">Último sábado del mes</option>
                            <option value="once">Jornada única</option>
                        </x-stark-select>

                        @if ($this->consultingRooms->isNotEmpty())
                            <x-stark-select name="consulting_room" wire:model="consulting_room" label="Consultorio asignado">
                                <option value="">Sin consultorio específico</option>
                                @foreach ($this->consultingRooms as $room)
                                    <option value="{{ $room->name }}">{{ $room->name }} ({{ $room->code }})</option>
                                @endforeach
                            </x-stark-select>
                        @else
                            <x-stark-input name="consulting_room" wire:model="consulting_room" label="Consultorio asignado" />
                        @endif

                        <x-stark-input name="start_date" type="date" wire:model="start_date" label="Fecha de inicio" required />
                        <x-stark-input name="end_date" type="date" wire:model="end_date" label="Fecha fin (opcional)" />
                        <x-stark-input name="max_slots" type="number" min="1" max="60" wire:model="max_slots" label="Cupos máximos" required />
                        <x-stark-input name="start_time" type="time" wire:model="start_time" label="Hora inicio" required />
                        <x-stark-input name="end_time" type="time" wire:model="end_time" label="Hora fin" required />
                        <x-stark-input name="slot_duration_minutes" type="number" min="10" max="120" wire:model="slot_duration_minutes" label="Minutos por consulta" required />
                        <x-stark-select name="schedule_status" wire:model="schedule_status" label="Estado inicial" required>
                            <option value="published">Publicada (abierta a citas)</option>
                            <option value="draft">Borrador (solo planificación)</option>
                        </x-stark-select>
                        <div class="sm:col-span-2">
                            <x-stark-input name="notes" wire:model="notes" label="Notas operativas (opcional)" placeholder="Indicaciones de consultorio o equipos" />
                        </div>

                        <div class="flex items-end justify-end gap-3 sm:col-span-2 lg:col-span-3">
                            <x-stark-button
                                type="button"
                                variant="white"
                                wire:click="$set('{{ $usesLegacyScheduleShowForm ? 'showForm' : 'showScheduleForm' }}', false)"
                            >
                                Cancelar
                            </x-stark-button>
                            <x-stark-button type="submit" variant="brand" data-test="submit-visit-schedule">
                                {{ $schedule_status === 'draft' ? 'Guardar borrador' : 'Publicar jornada' }}
                            </x-stark-button>
                        </div>
                    </form>
                </x-stark-card>
            @endcan
        @endif

        <x-stark-card contentClass="p-0">
            <div class="fluvia-cards-wrap overflow-x-auto">
                <table data-fluvia-cards="1" class="w-full border-collapse text-left text-sm">
                    <thead>
                        <tr class="border-b-2 border-stark-dark bg-stark-surface2 text-stark-text">
                            <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Especialista</th>
                            <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Fecha y horario</th>
                            <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Recurrencia / Consultorio</th>
                            <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Cupos</th>
                            <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Estado</th>
                            <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Honorarios / Fluvia</th>
                            <th class="px-4 py-3 text-right font-display text-xs font-bold uppercase tracking-wider">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y-2 divide-stark-border">
                        @forelse ($schedules as $schedule)
                            @php
                                $occupied = (int) ($schedule->active_appointments_count ?? 0);
                                $remaining = max(0, $schedule->max_slots - $occupied);
                            @endphp
                            <tr wire:key="schedule-{{ $schedule->id }}" class="bg-stark-alt-bg/30 schedule-stripes transition-colors hover:bg-stark-surface2/60">
                                <td class="px-4 py-3">
                                    <p class="font-display font-bold text-stark-dark">{{ $schedule->professional?->user?->name ?? 'Especialista' }}</p>
                                    <p class="text-xs text-stark-muted">{{ $schedule->professional?->specialty }}</p>
                                </td>
                                <td class="px-4 py-3 font-mono text-xs tabular-nums text-stark-text">
                                    <p>{{ $schedule->start_date->toDateString() }}</p>
                                    <p class="text-stark-muted">{{ substr($schedule->start_time, 0, 5) }} - {{ substr($schedule->end_time, 0, 5) }}</p>
                                </td>
                                <td class="px-4 py-3 text-xs text-stark-text">
                                    <p>{{ $schedule->recurrence_rule['label'] ?? 'Jornada programada' }}</p>
                                    <p class="text-stark-muted">{{ $schedule->consulting_room ?? 'Consultorio por definir' }}</p>
                                </td>
                                <td class="px-4 py-3 font-mono text-xs font-semibold tabular-nums text-stark-dark">
                                    {{ $remaining }} / {{ $schedule->max_slots }} libres
                                </td>
                                <td class="px-4 py-3">
                                    <x-status-badge :variant="$schedule->status->badgeVariant()">
                                        {{ $schedule->status->label() }}
                                    </x-status-badge>
                                </td>
                                <td class="px-4 py-3 font-mono text-xs tabular-nums">
                                    @foreach ($schedule->settlements->take(3) as $settlement)
                                        <p class="font-bold text-stark-dark">{{ $settlement->visit_date->format('d/m/Y') }} · COP {{ number_format((float) $settlement->amount, 0, ',', '.') }}</p>
                                        <p class="text-stark-muted">{{ $settlement->fluvia_payable_id ? 'CxP: '.$settlement->fluvia_payable_id : 'Liquidada (pendiente CxP)' }}</p>
                                    @endforeach
                                    @if ($schedule->settlements->count() > 3)
                                        <p class="text-stark-muted">y {{ $schedule->settlements->count() - 3 }} visita(s) más</p>
                                    @endif
                                    @if ($schedule->settlement_amount !== null)
                                        <p class="font-bold text-stark-dark">COP {{ number_format((float) $schedule->settlement_amount, 0, ',', '.') }}</p>
                                        <p class="text-stark-muted">{{ $schedule->fluvia_payable_id ? 'CxP: '.$schedule->fluvia_payable_id : 'Liquidada (pendiente CxP)' }}</p>
                                    @elseif ($schedule->settlements->isEmpty())
                                        <span class="text-stark-muted">Sin liquidar</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">
                                    @can('update', $schedule)
                                        <div class="flex flex-wrap justify-end gap-2">
                                            @if ($schedule->status === \App\Enums\VisitScheduleStatus::Draft)
                                                <x-stark-button
                                                    variant="secondary"
                                                    size="sm"
                                                    wire:click="transitionStatus({{ $schedule->id }}, 'published')"
                                                    data-test="publish-schedule-{{ $schedule->id }}"
                                                >
                                                    Publicar
                                                </x-stark-button>
                                            @endif
                                            @if ($schedule->status === \App\Enums\VisitScheduleStatus::Published)
                                                <x-stark-button
                                                    variant="secondary"
                                                    size="sm"
                                                    wire:click="transitionStatus({{ $schedule->id }}, 'confirmed')"
                                                    data-test="confirm-schedule-{{ $schedule->id }}"
                                                >
                                                    Confirmar
                                                </x-stark-button>
                                            @endif
                                            @if ($schedule->status === \App\Enums\VisitScheduleStatus::Confirmed)
                                                <x-stark-button
                                                    variant="white"
                                                    size="sm"
                                                    wire:click="transitionStatus({{ $schedule->id }}, 'completed')"
                                                >
                                                    Completar
                                                </x-stark-button>
                                            @endif
                                            @if (in_array($schedule->status, [\App\Enums\VisitScheduleStatus::Draft, \App\Enums\VisitScheduleStatus::Published, \App\Enums\VisitScheduleStatus::Confirmed], true))
                                                <x-stark-button
                                                    variant="danger"
                                                    size="sm"
                                                    wire:click="transitionStatus({{ $schedule->id }}, 'cancelled')"
                                                    data-test="cancel-schedule-{{ $schedule->id }}"
                                                >
                                                    Cancelar
                                                </x-stark-button>
                                            @endif
                                            @if (in_array($schedule->status, [\App\Enums\VisitScheduleStatus::Confirmed, \App\Enums\VisitScheduleStatus::Completed], true))
                                                @can('settleFees', $schedule)
                                                    <x-stark-button
                                                        variant="brand"
                                                        size="sm"
                                                        wire:click="openSettlement({{ $schedule->id }})"
                                                        data-test="settle-schedule-{{ $schedule->id }}"
                                                    >
                                                        Liquidar honorarios
                                                    </x-stark-button>
                                                @endcan
                                            @endif
                                        </div>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-8 text-center text-sm text-stark-muted">
                                    No hay jornadas de especialistas visitantes registradas en esta sede.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-stark-card>

        <x-stark-modal name="settle-fees-modal" title="Liquidar honorarios de una visita" maxWidth="lg">
            @if ($this->settlementPreview !== null)
                @php $preview = $this->settlementPreview; @endphp
                <form wire:submit="settleFees" class="space-y-4 text-sm">
                    <p class="font-semibold text-stark-dark">
                        {{ $preview['schedule']->professional?->user?->name ?? 'Especialista' }} · {{ $preview['schedule']->professional?->specialty }}
                    </p>

                    @if ($preview['dates'] === [])
                        <p class="text-stark-muted">No hay visitas pendientes de liquidar en esta jornada.</p>
                    @else
                        <x-stark-select name="settlement_date" wire:model.live="settlement_date" label="Fecha de la visita" required>
                            @foreach ($preview['dates'] as $date)
                                <option value="{{ $date }}">{{ \Carbon\CarbonImmutable::parse($date)->format('d/m/Y') }}</option>
                            @endforeach
                        </x-stark-select>

                        @if ($preview['fee'] !== null)
                            <div class="rounded-sm border-2 border-stark-dark bg-stark-surface2 p-3" data-test="settlement-preview">
                                <p class="font-mono text-lg font-bold tabular-nums text-stark-dark">COP {{ number_format($preview['fee']['amount'], 0, ',', '.') }}</p>
                                <p class="text-xs text-stark-muted">
                                    {{ $preview['fee']['basis']->label() }} · {{ $preview['fee']['attended'] }} cita(s) atendida(s)
                                    @if ($preview['fee']['base'] !== null)
                                        · {{ rtrim(rtrim(number_format((float) $preview['fee']['percentage'], 2, ',', '.'), '0'), ',') }} % de COP {{ number_format($preview['fee']['base'], 0, ',', '.') }}
                                        ({{ $preview['fee']['includes_medications'] ? 'incluye medicamentos' : 'sin medicamentos' }})
                                    @endif
                                </p>
                            </div>
                        @elseif ($preview['error'] !== null)
                            <p role="alert" class="rounded-sm border-2 border-stark-warning bg-stark-warning-bg px-3 py-2 text-xs font-semibold text-stark-warning">{{ $preview['error'] }}</p>
                        @endif

                        <x-stark-input name="settlement_amount" type="number" min="1" step="0.01" wire:model="settlement_amount" label="Valor manual (opcional, reemplaza el cálculo)" />

                        <div class="flex justify-end">
                            <x-stark-button type="submit" variant="brand" data-test="confirm-settlement">Liquidar visita</x-stark-button>
                        </div>
                    @endif
                </form>
            @endif
        </x-stark-modal>
    @endif
</section>
