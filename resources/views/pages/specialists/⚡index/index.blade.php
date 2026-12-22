<section class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            {{-- unslop-anything-ignore heavy-weight --}}
            <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">Especialistas visitantes</h1>
            <p class="mt-1 text-sm text-stark-muted">
                Programación de jornadas recurrentes, cupos por visita y confirmación de disponibilidad
            </p>
        </div>

        @can('create', \App\Models\SpecialistVisitSchedule::class)
            <x-stark-button
                variant="brand"
                wire:click="$toggle('showForm')"
                data-test="toggle-specialist-schedule-form"
            >
                <flux:icon.plus class="size-4" />
                {{ $showForm ? 'Cerrar formulario' : 'Programar visita' }}
            </x-stark-button>
        @endcan
    </div>

    <x-stark-validation-summary />

    @if ($showForm)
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

                    <div class="flex items-end justify-end gap-3 sm:col-span-2 lg:col-span-3">
                        <x-stark-button type="button" variant="white" wire:click="$set('showForm', false)">
                            Cancelar
                        </x-stark-button>
                        <x-stark-button type="submit" variant="brand" data-test="submit-visit-schedule">
                            Publicar jornada
                        </x-stark-button>
                    </div>
                </form>
            </x-stark-card>
        @endcan
    @endif

    <x-stark-card contentClass="p-0">
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-sm">
                <thead>
                    <tr class="border-b-2 border-stark-dark bg-stark-surface2 text-stark-text">
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Especialista</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Fecha y horario</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Recurrencia</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Cupos</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Estado</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider">Honorarios / Fluvia</th>
                        <th class="px-4 py-3 font-display text-xs font-bold uppercase tracking-wider text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y-2 divide-stark-border">
                    @forelse ($this->schedules as $schedule)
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
                                {{ $schedule->recurrence_rule['label'] ?? 'Jornada programada' }}
                            </td>
                            <td class="px-4 py-3 font-mono text-xs font-semibold tabular-nums text-stark-dark">
                                {{ $schedule->remainingSlots() }} / {{ $schedule->max_slots }} libres
                            </td>
                            <td class="px-4 py-3">
                                <x-status-badge :variant="$schedule->status->badgeVariant()">
                                    {{ $schedule->status->label() }}
                                </x-status-badge>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs tabular-nums">
                                @if ($schedule->settlement_amount !== null)
                                    <p class="font-bold text-stark-dark">COP {{ number_format((float) $schedule->settlement_amount, 0, ',', '.') }}</p>
                                    <p class="text-stark-muted">{{ $schedule->fluvia_payable_id ? 'CxP: '.$schedule->fluvia_payable_id : 'Liquidada (pendiente CxP)' }}</p>
                                @else
                                    <span class="text-stark-muted">Sin liquidar</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                @can('update', $schedule)
                                    <div class="flex justify-end gap-2">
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
                                        @if (in_array($schedule->status, [\App\Enums\VisitScheduleStatus::Confirmed, \App\Enums\VisitScheduleStatus::Completed], true) && $schedule->settled_at === null)
                                            <x-stark-button
                                                variant="brand"
                                                size="sm"
                                                wire:click="settleFees({{ $schedule->id }})"
                                                data-test="settle-schedule-{{ $schedule->id }}"
                                            >
                                                Liquidar honorarios
                                            </x-stark-button>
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
</section>
