@php
    $professionals = $this->professionals;
    $staffCount = $professionals->filter(fn ($p) => ! $p->isVisitingSpecialist())->count();
    $visitingCount = $professionals->filter(fn ($p) => $p->isVisitingSpecialist())->count();
    $activeCount = $professionals->where('is_active', true)->count();
@endphp

<section class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            {{-- unslop-anything-ignore heavy-weight --}}
            <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">Médicos y especialistas</h1>
            <p class="mt-1 text-sm text-stark-muted">
                Gestión de profesionales de planta, especialistas visitantes recurrentes, RETHUS y consultorios asignados
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            @can('viewAny', \App\Models\ConsultingRoom::class)
                <x-stark-button :href="route('consulting-rooms.index')" variant="white" size="sm" wire:navigate>
                    <flux:icon.building-office-2 class="size-4" />
                    Consultorios
                </x-stark-button>
            @endcan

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
        </div>
    </div>

    <x-stark-validation-summary />

    {{-- KPIs --}}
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
            <p class="text-xs font-medium text-stark-success">Profesionales activos</p>
            <p class="mt-0.5 font-display text-2xl font-bold tabular-nums text-stark-dark">{{ $activeCount }}</p>
        </div>
    </div>

    {{-- Formulario creación / edición --}}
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
                                <span>Vincular usuario existente sin perfil médico</span>
                            </label>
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

                        <x-stark-input name="rethus_number" wire:model="rethus_number" label="Número RETHUS" placeholder="RETHUS-2026-1045" required />
                        <x-stark-input name="specialty" wire:model="specialty" label="Especialidad médica" placeholder="Cardiología / Medicina General" required />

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

                    {{-- Asignación de consultorios --}}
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

    {{-- Filtros y listado --}}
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
                                @can('update', $prof)
                                    <div class="flex flex-wrap justify-end gap-2">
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
                                    </div>
                                @endcan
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
</section>
