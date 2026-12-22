@php
    $rooms = $this->consultingRooms;
    $activeCount = $rooms->where('is_active', true)->count();
    $assignedCount = $rooms->filter(fn ($r) => $r->professionals->isNotEmpty())->count();
    $visitingAssignments = $rooms->sum(fn ($r) => $r->professionals->filter(fn ($p) => $p->isVisitingSpecialist())->count());
@endphp

<section class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            {{-- unslop-anything-ignore heavy-weight --}}
            <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">Consultorios y asignación médica</h1>
            <p class="mt-1 text-sm text-stark-muted">
                Administración de consultorios físicos y asignación de médicos de planta y especialistas visitantes
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            @can('viewAny', \App\Models\Professional::class)
                <x-stark-button :href="route('professionals.index')" variant="white" size="sm" wire:navigate>
                    <flux:icon.user-circle class="size-4" />
                    Gestionar médicos
                </x-stark-button>
            @endcan

            @can('create', \App\Models\ConsultingRoom::class)
                <x-stark-button
                    variant="brand"
                    wire:click="startCreate"
                    data-test="create-consulting-room"
                >
                    <flux:icon.plus class="size-4" />
                    Nuevo consultorio
                </x-stark-button>
            @endcan
        </div>
    </div>

    <x-stark-validation-summary />

    {{-- KPIs --}}
    <div class="grid gap-3 sm:grid-cols-3">
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface px-4 py-3 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-muted">Consultorios activos</p>
            <p class="mt-0.5 font-display text-2xl font-bold tabular-nums text-stark-dark">{{ $activeCount }}</p>
        </div>
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-success-bg px-4 py-3 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-success">Con médico asignado</p>
            <p class="mt-0.5 font-display text-2xl font-bold tabular-nums text-stark-dark">{{ $assignedCount }}</p>
        </div>
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-alt-bg px-4 py-3 shadow-brutal-sm schedule-stripes">
            <p class="text-xs font-medium text-stark-alt">Asignaciones a visitantes</p>
            <p class="mt-0.5 font-display text-2xl font-bold tabular-nums text-stark-dark">{{ $visitingAssignments }}</p>
        </div>
    </div>

    {{-- Formulario de creación / edición --}}
    @if ($showForm)
        @can('create', \App\Models\ConsultingRoom::class)
            <x-stark-card>
                <x-slot:header>
                    <div class="flex items-center justify-between">
                        <span class="font-display text-sm font-bold">
                            {{ $editingId ? 'Editar consultorio y médicos asignados' : 'Nuevo consultorio' }}
                        </span>
                        <x-status-badge variant="info">Disponible en Agenda y Ajustes</x-status-badge>
                    </div>
                </x-slot:header>

                <form wire:submit="saveRoom" class="space-y-5">
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <x-stark-input name="code" wire:model="code" label="Código" placeholder="CONS-101" required />
                        <x-stark-input name="name" wire:model="name" label="Nombre del consultorio" placeholder="Consultorio 101" required />
                        <x-stark-input name="floor_or_wing" wire:model="floor_or_wing" label="Piso / Ala" placeholder="Piso 1 · Ala Norte" />
                        <x-stark-input name="specialty_focus" wire:model="specialty_focus" label="Uso / Especialidad principal" placeholder="Consulta Externa" />
                    </div>

                    <div class="grid gap-4 lg:grid-cols-3">
                        <div class="space-y-2 lg:col-span-2">
                            <p class="font-display text-xs font-bold text-stark-dark">
                                Médicos asignados (planta y especialistas visitantes)
                            </p>
                            <div class="grid gap-2 sm:grid-cols-2">
                                @forelse ($this->professionals as $prof)
                                    @php
                                        $isVisiting = $prof->isVisitingSpecialist();
                                    @endphp
                                    <label
                                        wire:key="room-prof-check-{{ $prof->id }}"
                                        class="flex cursor-pointer items-center justify-between gap-2 rounded-[6px] border-2 border-stark-border px-3 py-2 text-xs transition-colors hover:border-stark-dark {{ $isVisiting ? 'bg-stark-alt-bg/40 schedule-stripes' : 'bg-stark-surface' }}"
                                    >
                                        <span class="flex items-center gap-2">
                                            <input
                                                type="checkbox"
                                                value="{{ $prof->id }}"
                                                wire:model="professional_ids"
                                                class="h-4 w-4 rounded-xs border-2 border-stark-dark text-stark-brand focus:ring-stark-dark"
                                            />
                                            <span>
                                                <strong class="block font-display text-stark-dark">{{ $prof->user?->name ?? 'Médico' }}</strong>
                                                <span class="text-stark-muted">{{ $prof->specialty }}</span>
                                            </span>
                                        </span>
                                        <x-status-badge :variant="$isVisiting ? 'alt' : 'neutral'">
                                            {{ $prof->contract_type->label() }}
                                        </x-status-badge>
                                    </label>
                                @empty
                                    <p class="text-xs text-stark-muted">No hay médicos activos registrados aún.</p>
                                @endforelse
                            </div>
                        </div>

                        <div class="space-y-4">
                            <x-stark-select name="primary_professional_id" wire:model="primary_professional_id" label="Médico titular / principal">
                                <option value="">Sin médico titular fijo</option>
                                @foreach ($this->professionals as $prof)
                                    <option value="{{ $prof->id }}">
                                        {{ $prof->user?->name ?? 'Médico' }} ({{ $prof->contract_type->label() }})
                                    </option>
                                @endforeach
                            </x-stark-select>

                            <label class="flex items-center gap-2 rounded-[6px] border-2 border-stark-border bg-stark-bg px-3 py-2.5 text-xs font-semibold text-stark-dark">
                                <input type="checkbox" wire:model="is_active" class="h-4 w-4 rounded-xs border-2 border-stark-dark text-stark-brand" />
                                <span>Consultorio activo para agendamiento</span>
                            </label>
                        </div>
                    </div>

                    <div class="flex justify-end gap-3 border-t-2 border-stark-border pt-4">
                        <x-stark-button type="button" variant="white" wire:click="$set('showForm', false)">
                            Cancelar
                        </x-stark-button>
                        <x-stark-button type="submit" variant="brand" data-test="submit-consulting-room">
                            {{ $editingId ? 'Guardar cambios' : 'Crear consultorio' }}
                        </x-stark-button>
                    </div>
                </form>
            </x-stark-card>
        @endcan
    @endif

    {{-- Filtros y tabla --}}
    <x-stark-card contentClass="p-4 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="w-full sm:w-72">
                <x-stark-search name="search" wire:model.live.debounce.250ms="search" placeholder="Código, consultorio o médico..." aria-label="Buscar consultorios" />
            </div>

            <div class="w-full sm:w-48">
                <x-stark-select name="statusFilter" wire:model.live="statusFilter" aria-label="Filtrar por estado">
                    <option value="">Todos los estados</option>
                    <option value="active">Solo activos</option>
                    <option value="inactive">Inactivos</option>
                </x-stark-select>
            </div>
        </div>

        <div class="fluvia-cards-wrap overflow-x-auto">
            <table data-fluvia-cards="1" class="w-full border-collapse text-left text-xs">
                <thead class="border-b-2 border-stark-dark bg-stark-surface2">
                    <tr>
                        <th class="px-4 py-3 font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">Código / Nombre</th>
                        <th class="px-4 py-3 font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">Ubicación / Enfoque</th>
                        <th class="px-4 py-3 font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">Médicos asignados</th>
                        <th class="px-4 py-3 font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">Estado</th>
                        <th class="px-4 py-3 text-right font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-stark-border bg-stark-surface">
                    @forelse ($rooms as $room)
                        <tr wire:key="room-row-{{ $room->id }}" class="transition-colors hover:bg-stark-surface2/60">
                            <td class="px-4 py-3">
                                <p class="font-mono font-bold text-stark-dark">{{ $room->code }}</p>
                                <p class="font-display text-sm font-bold text-stark-dark">{{ $room->name }}</p>
                            </td>
                            <td class="px-4 py-3 text-stark-text">
                                <p class="font-semibold">{{ $room->floor_or_wing ?? 'Sede principal' }}</p>
                                <p class="text-stark-muted">{{ $room->specialty_focus ?? 'Multiespecialidad' }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1.5">
                                    @forelse ($room->professionals as $prof)
                                        @php
                                            $isPrimary = (bool) ($prof->pivot->is_primary ?? false);
                                            $isVisiting = $prof->isVisitingSpecialist();
                                        @endphp
                                        <span
                                            wire:key="room-{{ $room->id }}-prof-{{ $prof->id }}"
                                            class="inline-flex items-center gap-1 rounded-xs border border-stark-dark px-2 py-0.5 text-[11px] font-semibold {{ $isVisiting ? 'bg-stark-alt-bg text-stark-alt schedule-stripes' : 'bg-stark-surface2 text-stark-dark' }}"
                                        >
                                            <span>{{ $prof->user?->name ?? 'Médico' }}</span>
                                            @if ($isPrimary)
                                                <span class="font-mono text-[11px] font-bold text-stark-brand">(Titular)</span>
                                            @endif
                                            @if ($isVisiting)
                                                <span class="font-mono text-[11px]">(Visitante)</span>
                                            @endif
                                        </span>
                                    @empty
                                        <span class="text-stark-muted">Sin médicos asignados</span>
                                    @endforelse
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <x-status-badge :variant="$room->is_active ? 'success' : 'danger'">
                                    {{ $room->is_active ? 'Activo' : 'Inactivo' }}
                                </x-status-badge>
                            </td>
                            <td class="px-4 py-3 text-right">
                                @can('update', $room)
                                    <div class="flex flex-wrap justify-end gap-2">
                                        <x-stark-button
                                            type="button"
                                            variant="white"
                                            size="sm"
                                            wire:click="startEdit({{ $room->id }})"
                                            data-test="edit-room-{{ $room->id }}"
                                        >
                                            Editar / Asignar
                                        </x-stark-button>
                                        <x-stark-button
                                            type="button"
                                            :variant="$room->is_active ? 'danger' : 'secondary'"
                                            size="sm"
                                            wire:click="toggleStatus({{ $room->id }})"
                                        >
                                            {{ $room->is_active ? 'Inactivar' : 'Activar' }}
                                        </x-stark-button>
                                    </div>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-sm text-stark-muted">
                                No hay consultorios creados que coincidan con la búsqueda.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-stark-card>
</section>
