@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator<int, \App\Models\Appointment> $listAppointments */
    $sortIndicator = fn (string $col): string => $this->sortBy === $col ? ($this->sortDir === 'asc' ? '↑' : '↓') : '';
@endphp

<x-stark-card contentClass="p-0">
    <x-slot:header>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="font-display text-sm font-bold">Lista de citas · {{ $board['periodLabel'] }}</span>
            <span class="font-mono text-xs tabular-nums text-stark-border">
                {{ $listAppointments->total() }} {{ $listAppointments->total() === 1 ? 'registro' : 'registros' }}
            </span>
        </div>
    </x-slot:header>

    <div class="fluvia-cards-wrap overflow-x-auto">
        <table data-fluvia-cards="1" class="w-full border-collapse text-left text-xs">
            <thead class="border-b-2 border-stark-dark bg-stark-surface2">
                <tr>
                    <th class="px-4 py-3 font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">
                        <button type="button" wire:click="sortList('starts_at')" class="inline-flex items-center gap-1 hover:text-stark-brand focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark">
                            Fecha / Hora {{ $sortIndicator('starts_at') }}
                        </button>
                    </th>
                    <th class="px-4 py-3 font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">
                        <button type="button" wire:click="sortList('appointment_code')" class="inline-flex items-center gap-1 hover:text-stark-brand focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark">
                            Código {{ $sortIndicator('appointment_code') }}
                        </button>
                    </th>
                    <th class="px-4 py-3 font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">Paciente</th>
                    <th class="px-4 py-3 font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">Profesional</th>
                    <th class="px-4 py-3 font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">
                        <button type="button" wire:click="sortList('consulting_room')" class="inline-flex items-center gap-1 hover:text-stark-brand focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark">
                            Consultorio {{ $sortIndicator('consulting_room') }}
                        </button>
                    </th>
                    <th class="px-4 py-3 font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">
                        <button type="button" wire:click="sortList('copay_amount')" class="inline-flex items-center gap-1 hover:text-stark-brand focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark">
                            Copago {{ $sortIndicator('copay_amount') }}
                        </button>
                    </th>
                    <th class="px-4 py-3 font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">
                        <button type="button" wire:click="sortList('status')" class="inline-flex items-center gap-1 hover:text-stark-brand focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark">
                            Estado {{ $sortIndicator('status') }}
                        </button>
                    </th>
                    <th class="px-4 py-3 text-right font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-stark-border bg-stark-surface">
                @forelse ($listAppointments as $appointment)
                    @php
                        $localStart = $appointment->starts_at->setTimezone($tz);
                        $localEnd = $appointment->ends_at->setTimezone($tz);
                        $isVisiting = $appointment->professional?->isVisitingSpecialist() ?? false;
                    @endphp
                    <tr
                        wire:key="list-appt-{{ $appointment->id }}"
                        class="transition-colors hover:bg-stark-surface2/60 {{ $isVisiting ? 'schedule-stripes' : '' }}"
                    >
                        <td class="whitespace-nowrap px-4 py-3 font-mono tabular-nums text-stark-dark">
                            {{ $localStart->format('Y-m-d') }} · {{ $localStart->format('H:i') }}-{{ $localEnd->format('H:i') }}
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 font-mono font-semibold text-stark-text">
                            {{ $appointment->appointment_code }}
                        </td>
                        <td class="px-4 py-3 font-display font-bold text-stark-dark">
                            {{ $appointment->patient?->full_name_encrypted ?? 'Paciente' }}
                        </td>
                        <td class="px-4 py-3 text-stark-text">
                            <span class="font-semibold">{{ $appointment->professional?->user?->name ?? 'Profesional' }}</span>
                            @if ($isVisiting)
                                <x-status-badge variant="alt" class="ml-1">Visitante</x-status-badge>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-stark-muted">
                            {{ $appointment->consulting_room ?? 'Por asignar' }}
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 font-mono tabular-nums text-stark-dark">
                            COP {{ number_format((float) $appointment->copay_amount, 0, ',', '.') }}
                        </td>
                        <td class="px-4 py-3">
                            <x-status-badge :variant="$appointment->status->badgeVariant()">
                                {{ $appointment->status->label() }}
                            </x-status-badge>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex flex-wrap justify-end gap-2">
                                <x-stark-button
                                    type="button"
                                    variant="white"
                                    size="sm"
                                    wire:click="openDetail({{ $appointment->id }})"
                                >
                                    Detalle
                                </x-stark-button>

                                @can('create', \App\Models\ClinicalEncounter::class)
                                    @if ($appointment->status !== \App\Enums\AppointmentStatus::Cancelled)
                                        <x-stark-button
                                            type="button"
                                            variant="brand"
                                            size="sm"
                                            wire:click="openClinicalEncounter({{ $appointment->id }})"
                                        >
                                            Atender
                                        </x-stark-button>
                                    @endif
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-4 py-8 text-center text-sm text-stark-muted">
                            No hay citas registradas para los filtros actuales.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($listAppointments->hasPages())
        <x-slot:footer>
            {{ $listAppointments->links() }}
        </x-slot:footer>
    @endif
</x-stark-card>
