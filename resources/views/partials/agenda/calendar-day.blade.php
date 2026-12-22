@php
    $anchor = $board['anchorDate'];
    $dateKey = $anchor->toDateString();
    $hoursCount = max(4, $settings->grid_end_hour - $settings->grid_start_hour);
    $slotMinutes = in_array($settings->slot_interval_minutes, [15, 20, 30, 60], true) ? $settings->slot_interval_minutes : 15;
    $slotHeightClass = match ($slotMinutes) {
        20 => 'h-4',
        30 => 'h-6',
        60 => 'h-12',
        default => 'h-3',
    };
    $slotsPerHour = intdiv(60, $slotMinutes);
    $dayHours = $settings->hoursForIsoWeekday($anchor->isoWeekday());
    $nowLocal = \Carbon\CarbonImmutable::now($tz);
    $showNowLine = $nowLocal->isSameDay($anchor)
        && $nowLocal->hour >= $settings->grid_start_hour
        && $nowLocal->hour < $settings->grid_end_hour;
    $nowRowStart = $showNowLine
        ? max(1, intdiv((($nowLocal->hour - $settings->grid_start_hour) * 60) + $nowLocal->minute, 5) + 1)
        : 1;
@endphp

<x-stark-card contentClass="p-0 overflow-x-auto">
    <x-slot:header>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="font-display text-sm font-bold">
                Día · {{ ucfirst($anchor->locale('es')->translatedFormat('l d \\d\\e F Y')) }}
            </span>
            <span class="font-mono text-xs tabular-nums text-stark-border">
                @if ($dayHours['enabled'])
                    Horario: {{ collect($dayHours['shifts'])->map(fn ($s) => $s['start'].'-'.$s['end'])->implode(' · ') }}
                @else
                    Clínica cerrada según ajustes
                @endif
            </span>
        </div>
    </x-slot:header>

    <div class="min-w-[460px]">
        <div class="grid grid-cols-[64px_1fr] bg-stark-surface">
            {{-- Columna de horas --}}
            <div class="border-r-2 border-stark-dark bg-stark-surface2">
                @for ($hour = $settings->grid_start_hour; $hour < $settings->grid_end_hour; $hour++)
                    <div class="flex h-12 items-start justify-end border-b border-stark-border pr-2 pt-1 font-mono text-[11px] font-semibold tabular-nums text-stark-muted">
                        {{ sprintf('%02d:00', $hour) }}
                    </div>
                @endfor
            </div>

            {{-- Columna de eventos del día --}}
            @php
                $colMeta = [
                    'colKey' => 'day-'.$dateKey,
                    'date' => $dateKey,
                    'isoWeekday' => $anchor->isoWeekday(),
                    'professionalId' => $this->filterProfessionalId !== '' ? (int) $this->filterProfessionalId : null,
                ];
            @endphp
            <div
                data-agenda-col="{{ $colMeta['colKey'] }}"
                x-on:dragover="onColumnDragOver($event, @js($colMeta))"
                x-on:drop="onColumnDrop($event, @js($colMeta))"
                class="relative {{ $dayHours['enabled'] ? 'bg-stark-surface' : 'bg-stark-surface2/80 schedule-block-stripes' }}"
            >
                {{-- Grilla de franjas clicables (accesibles con teclado) --}}
                <div class="flex flex-col">
                    @for ($hour = $settings->grid_start_hour; $hour < $settings->grid_end_hour; $hour++)
                        @for ($step = 0; $step < $slotsPerHour; $step++)
                            @php
                                $slotMin = $step * $slotMinutes;
                                $slotTime = sprintf('%02d:%02d', $hour, $slotMin);
                                $isHourBottom = ($step + 1) === $slotsPerHour;
                                $isHalfHourBottom = ! $isHourBottom && (($slotMin + $slotMinutes) === 30);
                            @endphp
                            @if ($canBook)
                                <button
                                    type="button"
                                    wire:click="openBookingAt('{{ $dateKey }}', '{{ $slotTime }}')"
                                    aria-label="Agendar cita el {{ $dateKey }} a las {{ $slotTime }}"
                                    class="w-full {{ $slotHeightClass }} text-left transition-colors hover:bg-stark-accent-bg/40 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-stark-brand {{ $isHourBottom ? 'border-b border-stark-border' : ($isHalfHourBottom ? 'border-b border-dashed border-stark-border/70' : '') }}"
                                ></button>
                            @else
                                <div class="w-full {{ $slotHeightClass }} {{ $isHourBottom ? 'border-b border-stark-border' : ($isHalfHourBottom ? 'border-b border-dashed border-stark-border/70' : '') }}"></div>
                            @endif
                        @endfor
                    @endfor
                </div>

                {{-- Capa de bloques y citas sobre grilla CSS de 5 minutos --}}
                <div class="pointer-events-none absolute inset-0 grid grid-cols-12 agenda-rows-{{ $hoursCount }}">
                    {{-- Jornadas de especialistas visitantes --}}
                    @foreach ($board['visitingByDate'][$dateKey] ?? [] as $visit)
                        <div
                            wire:key="day-visit-{{ $visit['schedule']->id }}"
                            class="agenda-rs-{{ $visit['row_start'] }} agenda-rn-{{ $visit['row_span'] }} col-span-12 border-l-4 border-stark-alt bg-stark-alt-bg/40 px-2 py-0.5 schedule-stripes"
                        >
                            <span class="font-display text-[11px] font-bold text-stark-alt">
                                Jornada visitante: {{ $visit['professional_name'] }} · {{ $visit['remaining_slots'] }}/{{ $visit['max_slots'] }} cupos
                            </span>
                        </div>
                    @endforeach

                    {{-- Bloqueos de Google Calendar (sin PHI) --}}
                    @foreach ($board['busyBlocks'] as $block)
                        @if ($block['date'] === $dateKey)
                            <div
                                wire:key="day-busy-{{ $block['id'] }}"
                                class="agenda-rs-{{ $block['row_start'] }} agenda-rn-{{ $block['row_span'] }} col-span-12 m-0.5 rounded-sm border-2 border-dashed border-stark-dark/60 bg-stark-surface2/90 px-2 py-0.5 schedule-block-stripes"
                            >
                                <span class="font-mono text-[11px] font-semibold text-stark-muted">
                                    Ocupado Gmail · {{ $block['professional_name'] }} ({{ $block['start_time'] }} - {{ $block['end_time'] }})
                                </span>
                            </div>
                        @endif
                    @endforeach

                    {{-- Línea "Ahora" --}}
                    @if ($showNowLine)
                        <div class="agenda-rs-{{ $nowRowStart }} agenda-rn-1 col-span-12 z-20 flex items-center">
                            <span class="rounded-xs bg-stark-danger px-1 font-mono text-[11px] font-bold leading-none text-stark-surface">Ahora</span>
                            <div class="h-0.5 w-full bg-stark-danger"></div>
                        </div>
                    @endif

                    {{-- Citas médicas --}}
                    @foreach ($board['dayLayouts'][$dateKey] ?? [] as $layout)
                        @include('partials.agenda.event-card', [
                            'appointment' => $layout['appointment'],
                            'rowStart' => $layout['row_start'],
                            'rowSpan' => $layout['row_span'],
                            'lane' => $layout['lane'],
                            'laneCount' => $layout['lane_count'],
                            'contextKey' => 'day-'.$dateKey,
                            'board' => $board,
                            'tz' => $tz,
                            'canReschedule' => $canReschedule,
                        ])
                    @endforeach

                    {{-- Previsualización dinámica al arrastrar --}}
                    <template x-if="preview && preview.colKey === '{{ $colMeta['colKey'] }}'">
                        <div
                            :class="`agenda-rs-${preview.rowStart} agenda-rn-${preview.rowSpan} col-span-12 z-30 m-0.5 rounded-sm border-2 px-2 py-1 text-[11px] font-bold shadow-brutal ${preview.status === 'bad' ? 'border-stark-danger bg-stark-danger-bg text-stark-danger' : (preview.status === 'warn' ? 'border-stark-accent bg-stark-accent-bg text-stark-dark' : 'border-stark-brand bg-stark-surface text-stark-dark')}`"
                        >
                            <span class="font-mono tabular-nums" x-text="`${preview.startTime} - ${preview.endTime}`"></span>
                            <span class="ml-1" x-text="preview.message"></span>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>
</x-stark-card>
