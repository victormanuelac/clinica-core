@php
    $days = $board['days'];
    $hoursCount = max(4, $settings->grid_end_hour - $settings->grid_start_hour);
    $slotMinutes = in_array($settings->slot_interval_minutes, [15, 20, 30, 60], true) ? $settings->slot_interval_minutes : 15;
    $slotHeightClass = match ($slotMinutes) {
        20 => 'h-4',
        30 => 'h-6',
        60 => 'h-12',
        default => 'h-3',
    };
    $slotsPerHour = intdiv(60, $slotMinutes);
    $nowLocal = \Carbon\CarbonImmutable::now($tz);
@endphp

<x-stark-card contentClass="p-0 overflow-x-auto">
    <x-slot:header>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="font-display text-sm font-bold">Semana · {{ $board['periodLabel'] }}</span>
            <span class="text-xs text-stark-border">
                {{ $canReschedule ? 'Arrastra citas en pasos de '.$slotMinutes.' min o haz clic en un espacio libre' : 'Haz clic en una cita para ver detalles y gestionar atención' }}
            </span>
        </div>
    </x-slot:header>

    <div class="min-w-[840px]">
        {{-- Cabecera de días --}}
        <div class="grid grid-cols-[64px_repeat(7,minmax(0,1fr))] border-b-2 border-stark-dark bg-stark-surface2">
            <div class="border-r-2 border-stark-dark px-2 py-2 font-mono text-[11px] font-semibold text-stark-muted">
                Hora
            </div>
            @foreach ($days as $day)
                @php
                    $isToday = $day->isSameDay($nowLocal);
                    $dayCfg = $settings->hoursForIsoWeekday($day->isoWeekday());
                    $dayKey = $day->toDateString();
                    $dayCount = count($board['dayLayouts'][$dayKey] ?? []);
                @endphp
                <button
                    type="button"
                    wire:key="week-hdr-{{ $dayKey }}"
                    wire:click="openDay('{{ $dayKey }}')"
                    class="flex flex-col items-start border-r border-stark-border px-2.5 py-2 text-left transition-colors hover:bg-stark-bg focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-stark-brand last:border-r-0 {{ $isToday ? 'bg-stark-accent-bg/60' : '' }}"
                >
                    <div class="flex w-full items-center justify-between gap-1">
                        <span class="font-display text-xs font-bold {{ $isToday ? 'text-stark-brand' : 'text-stark-dark' }}">
                            {{ ucfirst($day->locale('es')->translatedFormat('D d')) }}
                        </span>
                        <span class="font-mono text-[11px] tabular-nums text-stark-muted">{{ $dayCount }}</span>
                    </div>
                    @if (! $dayCfg['enabled'])
                        <span class="text-[11px] text-stark-muted">Cerrado</span>
                    @endif
                </button>
            @endforeach
        </div>

        {{-- Cuerpo de horas y 7 columnas --}}
        <div class="grid grid-cols-[64px_repeat(7,minmax(0,1fr))]">
            {{-- Eje horario --}}
            <div class="border-r-2 border-stark-dark bg-stark-surface2">
                @for ($hour = $settings->grid_start_hour; $hour < $settings->grid_end_hour; $hour++)
                    <div class="flex h-12 items-start justify-end border-b border-stark-border pr-2 pt-1 font-mono text-[11px] font-semibold tabular-nums text-stark-muted">
                        {{ sprintf('%02d:00', $hour) }}
                    </div>
                @endfor
            </div>

            {{-- Columnas por día --}}
            @foreach ($days as $day)
                @php
                    $dayKey = $day->toDateString();
                    $dayCfg = $settings->hoursForIsoWeekday($day->isoWeekday());
                    $isToday = $day->isSameDay($nowLocal);
                    $showNow = $isToday && $nowLocal->hour >= $settings->grid_start_hour && $nowLocal->hour < $settings->grid_end_hour;
                    $nowRowStart = $showNow
                        ? max(1, intdiv((($nowLocal->hour - $settings->grid_start_hour) * 60) + $nowLocal->minute, 5) + 1)
                        : 1;
                    $colMeta = [
                        'colKey' => 'week-'.$dayKey,
                        'date' => $dayKey,
                        'isoWeekday' => $day->isoWeekday(),
                        'professionalId' => $this->filterProfessionalId !== '' ? (int) $this->filterProfessionalId : null,
                    ];
                @endphp
                <div
                    wire:key="week-col-{{ $dayKey }}"
                    data-agenda-col="{{ $colMeta['colKey'] }}"
                    x-on:dragover="onColumnDragOver($event, @js($colMeta))"
                    x-on:drop="onColumnDrop($event, @js($colMeta))"
                    class="relative border-r border-stark-border last:border-r-0 {{ $dayCfg['enabled'] ? ($isToday ? 'bg-stark-accent-bg/20' : 'bg-stark-surface') : 'bg-stark-surface2/80 schedule-block-stripes' }}"
                >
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
                                        wire:click="openBookingAt('{{ $dayKey }}', '{{ $slotTime }}')"
                                        aria-label="Agendar cita el {{ $dayKey }} a las {{ $slotTime }}"
                                        class="w-full {{ $slotHeightClass }} text-left transition-colors hover:bg-stark-accent-bg/40 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-stark-brand {{ $isHourBottom ? 'border-b border-stark-border' : ($isHalfHourBottom ? 'border-b border-dashed border-stark-border/70' : '') }}"
                                    ></button>
                                @else
                                    <div class="w-full {{ $slotHeightClass }} {{ $isHourBottom ? 'border-b border-stark-border' : ($isHalfHourBottom ? 'border-b border-dashed border-stark-border/70' : '') }}"></div>
                                @endif
                            @endfor
                        @endfor
                    </div>

                    <div class="pointer-events-none absolute inset-0 grid grid-cols-12 agenda-rows-{{ $hoursCount }}">
                        @foreach ($board['visitingByDate'][$dayKey] ?? [] as $visit)
                            <div
                                wire:key="week-visit-{{ $dayKey }}-{{ $visit['schedule']->id }}"
                                class="agenda-rs-{{ $visit['row_start'] }} agenda-rn-{{ $visit['row_span'] }} col-span-12 border-l-4 border-stark-alt bg-stark-alt-bg/35 px-1 py-0.5 schedule-stripes"
                            >
                                <span class="block truncate font-display text-[11px] font-bold text-stark-alt">
                                    Visitante · {{ $visit['professional_name'] }}
                                </span>
                            </div>
                        @endforeach

                        @foreach ($board['busyBlocks'] as $block)
                            @if ($block['date'] === $dayKey)
                                <div
                                    wire:key="week-busy-{{ $block['id'] }}"
                                    class="agenda-rs-{{ $block['row_start'] }} agenda-rn-{{ $block['row_span'] }} col-span-12 m-0.5 rounded-sm border border-dashed border-stark-dark/60 bg-stark-surface2/90 px-1 py-0.5 schedule-block-stripes"
                                >
                                    <span class="block truncate font-mono text-[11px] text-stark-muted">
                                        Ocupado {{ $block['start_time'] }}
                                    </span>
                                </div>
                            @endif
                        @endforeach

                        @if ($showNow)
                            <div class="agenda-rs-{{ $nowRowStart }} agenda-rn-1 col-span-12 z-20 flex items-center">
                                <span class="h-2.5 w-1 bg-stark-danger"></span>
                                <div class="h-0.5 w-full bg-stark-danger"></div>
                            </div>
                        @endif

                        @foreach ($board['dayLayouts'][$dayKey] ?? [] as $layout)
                            @include('partials.agenda.event-card', [
                                'appointment' => $layout['appointment'],
                                'rowStart' => $layout['row_start'],
                                'rowSpan' => $layout['row_span'],
                                'lane' => $layout['lane'],
                                'laneCount' => $layout['lane_count'],
                                'contextKey' => 'week-'.$dayKey,
                                'board' => $board,
                                'tz' => $tz,
                                'canReschedule' => $canReschedule,
                            ])
                        @endforeach

                        <template x-if="preview && preview.colKey === '{{ $colMeta['colKey'] }}'">
                            <div
                                :class="`agenda-rs-${preview.rowStart} agenda-rn-${preview.rowSpan} col-span-12 z-30 m-0.5 rounded-sm border-2 px-1.5 py-0.5 text-[11px] font-bold shadow-brutal ${preview.status === 'bad' ? 'border-stark-danger bg-stark-danger-bg text-stark-danger' : (preview.status === 'warn' ? 'border-stark-accent bg-stark-accent-bg text-stark-dark' : 'border-stark-brand bg-stark-surface text-stark-dark')}`"
                            >
                                <span class="font-mono tabular-nums" x-text="`${preview.startTime}-${preview.endTime}`"></span>
                            </div>
                        </template>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</x-stark-card>
