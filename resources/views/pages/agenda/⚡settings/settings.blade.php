@php
    $canEdit = auth()->user()?->can('update', \App\Models\ClinicScheduleSetting::class) ?? false;
@endphp

<section class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            {{-- unslop-anything-ignore heavy-weight --}}
            <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">Ajustes de agenda</h1>
            <p class="mt-1 text-sm text-stark-muted">
                Horarios de atención por día, intervalo de turnos y matriz de permisos clínicos
            </p>
        </div>

        <x-stark-button :href="route('agenda.index')" variant="white" wire:navigate>
            <flux:icon.arrow-left class="size-4" />
            Volver a Agenda
        </x-stark-button>
    </div>

    <x-stark-validation-summary />

    @if (! $canEdit)
        <div role="status" class="rounded-[6px] border-2 border-stark-dark bg-stark-info-bg px-4 py-3 text-xs font-semibold text-stark-dark shadow-brutal-sm">
            Vista de solo lectura: únicamente el Administrador de IPS puede modificar los horarios de la clínica.
        </div>
    @endif

    <form wire:submit="saveSettings" class="grid gap-6 lg:grid-cols-3">
        {{-- Parámetros generales --}}
        <x-stark-card>
            <x-slot:header>
                <span class="font-display text-sm font-bold">Parámetros de grilla</span>
            </x-slot:header>

            <div class="space-y-4">
                <x-stark-select name="slot_interval_minutes" wire:model="slot_interval_minutes" label="Duración base de turno (minutos)" :disabled="! $canEdit">
                    <option value="15">15 minutos</option>
                    <option value="20">20 minutos</option>
                    <option value="30">30 minutos</option>
                    <option value="60">60 minutos</option>
                </x-stark-select>

                <div class="grid grid-cols-2 gap-3">
                    <x-stark-select name="grid_start_hour" wire:model="grid_start_hour" label="Hora inicio" :disabled="! $canEdit">
                        @for ($h = 5; $h <= 11; $h++)
                            <option value="{{ $h }}">{{ sprintf('%02d:00', $h) }}</option>
                        @endfor
                    </x-stark-select>

                    <x-stark-select name="grid_end_hour" wire:model="grid_end_hour" label="Hora cierre" :disabled="! $canEdit">
                        @for ($h = 13; $h <= 22; $h++)
                            <option value="{{ $h }}">{{ sprintf('%02d:00', $h) }}</option>
                        @endfor
                    </x-stark-select>
                </div>

                @php
                    $roomsList = $this->consultingRooms;
                    $roomNames = $roomsList->pluck('name')->all();
                @endphp
                <div class="space-y-1.5">
                    <x-stark-select name="default_consulting_room" wire:model="default_consulting_room" label="Consultorio predeterminado" :disabled="! $canEdit">
                        <option value="">Sin consultorio predeterminado</option>
                        @foreach ($roomsList as $room)
                            <option value="{{ $room->name }}">
                                {{ $room->name }} ({{ $room->code }})@if ($room->professionals->isNotEmpty()) — {{ $room->professionals->map(fn ($p) => $p->user?->name)->filter()->implode(', ') }}@endif
                            </option>
                        @endforeach
                        @if ($default_consulting_room !== '' && ! in_array($default_consulting_room, $roomNames, true))
                            <option value="{{ $default_consulting_room }}">{{ $default_consulting_room }} (registrado previamente)</option>
                        @endif
                    </x-stark-select>

                    <div class="flex items-center justify-between text-xs text-stark-muted">
                        <span>{{ $roomsList->isEmpty() ? 'Aún no hay consultorios creados en la clínica.' : $roomsList->count().' consultorios activos disponibles' }}</span>
                        @can('viewAny', \App\Models\ConsultingRoom::class)
                            <a href="{{ route('consulting-rooms.index') }}" wire:navigate class="font-display font-bold text-stark-brand hover:underline">
                                Gestionar consultorios
                            </a>
                        @endcan
                    </div>
                </div>

                <label class="flex items-start gap-2.5 rounded-[6px] border-2 border-stark-border bg-stark-bg p-3 text-xs text-stark-text">
                    <input
                        type="checkbox"
                        wire:model="allow_double_booking"
                        @disabled(! $canEdit)
                        class="mt-0.5 h-4 w-4 rounded-xs border-2 border-stark-dark text-stark-brand focus:ring-stark-dark"
                    />
                    <span>
                        <strong class="block font-display text-stark-dark">Permitir sobreturnos al reprogramar</strong>
                        <span class="text-stark-muted">Desactivado por defecto para proteger la integridad de cupos con bloqueo pesimista.</span>
                    </span>
                </label>

                @if ($canEdit)
                    <x-stark-button type="submit" variant="brand" class="w-full" data-test="save-agenda-settings">
                        Guardar configuración
                    </x-stark-button>
                @endif
            </div>
        </x-stark-card>

        {{-- Horarios de atención por día --}}
        <div class="lg:col-span-2">
            <x-stark-card>
                <x-slot:header>
                    <span class="font-display text-sm font-bold">Horario de atención por día</span>
                </x-slot:header>

                <div class="divide-y-2 divide-stark-border">
                    @foreach ($this->weekdayLabels as $dayKey => $dayName)
                        @php
                            $dayCfg = $business_hours[$dayKey] ?? ['enabled' => false, 'shifts' => []];
                            $isEnabled = (bool) ($dayCfg['enabled'] ?? false);
                            $shifts = is_array($dayCfg['shifts'] ?? null) ? $dayCfg['shifts'] : [];
                        @endphp
                        <div wire:key="day-cfg-{{ $dayKey }}" class="flex flex-col gap-3 py-3 first:pt-0 last:pb-0 sm:flex-row sm:items-start sm:justify-between">
                            <div class="flex items-center gap-3 sm:w-44">
                                @if ($canEdit)
                                    <button
                                        type="button"
                                        wire:click="toggleDay('{{ $dayKey }}')"
                                        class="rounded-sm border-2 px-2.5 py-1 font-display text-xs font-bold transition-colors focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark {{ $isEnabled ? 'border-stark-dark bg-stark-success-bg text-stark-success' : 'border-stark-border bg-stark-surface2 text-stark-muted' }}"
                                    >
                                        {{ $isEnabled ? 'Abierto' : 'Cerrado' }}
                                    </button>
                                @else
                                    <x-status-badge :variant="$isEnabled ? 'success' : 'neutral'">
                                        {{ $isEnabled ? 'Abierto' : 'Cerrado' }}
                                    </x-status-badge>
                                @endif
                                <span class="font-display text-sm font-bold text-stark-dark">{{ $dayName }}</span>
                            </div>

                            <div class="flex-1 space-y-2">
                                @if ($isEnabled)
                                    @foreach ($shifts as $idx => $shift)
                                        <div wire:key="day-{{ $dayKey }}-shift-{{ $idx }}" class="flex flex-wrap items-center gap-2">
                                            <input
                                                type="time"
                                                aria-label="Inicio franja {{ $idx + 1 }} del {{ $dayName }}"
                                                wire:model="business_hours.{{ $dayKey }}.shifts.{{ $idx }}.start"
                                                @disabled(! $canEdit)
                                                class="rounded-sm border-2 border-stark-border bg-stark-surface px-2.5 py-1.5 font-mono text-xs text-stark-dark focus:border-stark-dark focus:outline-hidden"
                                            />
                                            <span class="text-xs text-stark-muted">a</span>
                                            <input
                                                type="time"
                                                aria-label="Fin franja {{ $idx + 1 }} del {{ $dayName }}"
                                                wire:model="business_hours.{{ $dayKey }}.shifts.{{ $idx }}.end"
                                                @disabled(! $canEdit)
                                                class="rounded-sm border-2 border-stark-border bg-stark-surface px-2.5 py-1.5 font-mono text-xs text-stark-dark focus:border-stark-dark focus:outline-hidden"
                                            />

                                            @if ($canEdit && count($shifts) > 1)
                                                <x-stark-button type="button" variant="danger" size="sm" wire:click="removeShift('{{ $dayKey }}', {{ $idx }})">
                                                    Quitar
                                                </x-stark-button>
                                            @endif
                                        </div>
                                    @endforeach

                                    @if ($canEdit)
                                        <x-stark-button type="button" variant="white" size="sm" wire:click="addShift('{{ $dayKey }}')">
                                            <flux:icon.plus class="size-3.5" />
                                            Añadir franja
                                        </x-stark-button>
                                    @endif
                                @else
                                    <p class="text-xs text-stark-muted">Sin atención programada para este día.</p>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-stark-card>
        </div>
    </form>

    {{-- Matriz visual de permisos RBAC clínicos --}}
    <x-stark-card contentClass="p-0 overflow-x-auto">
        <x-slot:header>
            <span class="font-display text-sm font-bold">Quién puede hacer qué en la agenda</span>
        </x-slot:header>

        <table class="w-full border-collapse text-left text-xs">
            <thead class="border-b-2 border-stark-dark bg-stark-surface2">
                <tr>
                    <th class="px-4 py-3 font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">Rol clínico / IPS</th>
                    <th class="px-4 py-3 font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">Ver grilla</th>
                    <th class="px-4 py-3 font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">Crear y reprogramar</th>
                    <th class="px-4 py-3 font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">Estados clínicos</th>
                    <th class="px-4 py-3 font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">Ajustes IPS</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-stark-border bg-stark-surface">
                <tr>
                    <td class="px-4 py-3 font-display font-bold text-stark-dark">Admin IPS</td>
                    <td class="px-4 py-3"><x-status-badge variant="success">Toda la clínica</x-status-badge></td>
                    <td class="px-4 py-3"><x-status-badge variant="success">Permitido</x-status-badge></td>
                    <td class="px-4 py-3"><x-status-badge variant="success">Todas las citas</x-status-badge></td>
                    <td class="px-4 py-3"><x-status-badge variant="success">Edita</x-status-badge></td>
                </tr>
                <tr>
                    <td class="px-4 py-3 font-display font-bold text-stark-dark">Recepción</td>
                    <td class="px-4 py-3"><x-status-badge variant="success">Toda la clínica</x-status-badge></td>
                    <td class="px-4 py-3"><x-status-badge variant="success">Permitido</x-status-badge></td>
                    <td class="px-4 py-3"><x-status-badge variant="success">Todas las citas</x-status-badge></td>
                    <td class="px-4 py-3"><x-status-badge variant="neutral">Solo lectura</x-status-badge></td>
                </tr>
                <tr>
                    <td class="px-4 py-3 font-display font-bold text-stark-dark">Médico / Especialista visitante</td>
                    <td class="px-4 py-3"><x-status-badge variant="success">Toda la clínica</x-status-badge></td>
                    <td class="px-4 py-3"><x-status-badge variant="danger">Restringido</x-status-badge></td>
                    <td class="px-4 py-3"><x-status-badge variant="accent">Solo citas propias (En sala, Atención, Atendida, Inasistencia)</x-status-badge></td>
                    <td class="px-4 py-3"><x-status-badge variant="neutral">Solo lectura</x-status-badge></td>
                </tr>
                <tr>
                    <td class="px-4 py-3 font-display font-bold text-stark-dark">Facturador / Auditor</td>
                    <td class="px-4 py-3"><x-status-badge variant="info">Solo lectura</x-status-badge></td>
                    <td class="px-4 py-3"><x-status-badge variant="danger">Sin permiso</x-status-badge></td>
                    <td class="px-4 py-3"><x-status-badge variant="danger">Sin permiso</x-status-badge></td>
                    <td class="px-4 py-3"><x-status-badge variant="neutral">Sin permiso</x-status-badge></td>
                </tr>
            </tbody>
        </table>
    </x-stark-card>
</section>
