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
    $dayCfg = $settings->hoursForIsoWeekday($anchor->isoWeekday());
    $nowLocal = \Carbon\CarbonImmutable::now($tz);
    $showNow = $nowLocal->isSameDay($anchor) && $nowLocal->hour >= $settings->grid_start_hour && $nowLocal->hour < $settings->grid_end_hour;
    $nowRowStart = $showNow
        ? max(1, intdiv((($nowLocal->hour - $settings->grid_start_hour) * 60) + $nowLocal->minute, 5) + 1)
        : 1;
@endphp

<x-stark-card contentClass="p-0 overflow-x-auto">
    <x-slot:header>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="font-display text-sm font-bold">
                Por profesional · {{ ucfirst($anchor->locale('es')->translatedFormat('l d M Y')) }}
            </span>
            <span class="text-xs text-stark-border">
                {{ $professionals->count() }} {{ $professionals->count() === 1 ? 'profesional visible' : 'profesionales visibles' }}
            </span>
        </div>
    </x-slot:header>

    @if ($professionals->isEmpty())
        <div class="p-8 text-center text-sm text-stark-muted">
            No hay profesionales activos que coincidan con el filtro seleccionado.
        </div>
    @else
        <div class="min-w-[680px]">
            {{-- Cabecera de recursos --}}
            <div class="flex border-b-2 border-stark-dark bg-stark-surface2">
                <div class="w-16 shrink-0 border-r-2 border-stark-dark px-2 py-2.5 font-mono text-[11px] font-semibold text-stark-muted">
                    Hora
                </div>

                @foreach ($professionals as $prof)
                    @php
                        $profLayouts = $board['profLayouts'][$prof->id] ?? [];
                        $profCount = count($profLayouts);
                        $occStep = min(100, (int) (round((min(1, $profCount / 8) * 100) / 5) * 5));
                        $tone = $board['professionalTones'][$prof->id] ?? ['dot' => 'bg-stark-brand'];
                        $initials = collect(explode(' ', trim($prof->user?->name ?? 'PR')))
                            ->filter()
                            ->take(2)
                            ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
                            ->implode('');
                    @endphp
                    <div
                        wire:key="pro-hdr-{{ $prof->id }}"
                        class="min-w-[200px] flex-1 border-r border-stark-border px-3 py-2.5 last:border-r-0"
                    >
                        <div class="flex items-center gap-2">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-sm border-2 border-stark-dark font-display text-xs font-bold text-stark-surface {{ $tone['dot'] }}">
                                {{ $initials ?: 'DR' }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-display text-xs font-bold text-stark-dark">
                                    {{ $prof->user?->name ?? 'Profesional' }}
                                </p>
                                <p class="truncate text-[11px] text-stark-muted">
                                    {{ $prof->specialty }}
                                </p>
                            </div>
                        </div>
                        <div class="mt-2 flex items-center gap-2">
                            <div class="h-1.5 flex-1 overflow-hidden rounded-xs border border-stark-dark bg-stark-surface">
                                <div class="h-full bg-stark-brand occ-w-{{ $occStep }}"></div>
                            </div>
                            <span class="font-mono text-[11px] font-semibold tabular-nums text-stark-dark">{{ $profCount }}</span>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Columnas por profesional --}}
            <div class="flex">
                <div class="w-16 shrink-0 border-r-2 border-stark-dark bg-stark-surface2">
                    @for ($hour = $settings->grid_start_hour; $hour < $settings->grid_end_hour; $hour++)
                        <div class="flex h-12 items-start justify-end border-b border-stark-border pr-2 pt-1 font-mono text-[11px] font-semibold tabular-nums text-stark-muted">
                            {{ sprintf('%02d:00', $hour) }}
                        </div>
                    @endfor
                </div>

                @foreach ($professionals as $prof)
                    @php
                        $colMeta = [
                            'colKey' => 'prof-'.$prof->id.'-'.$dateKey,
                            'date' => $dateKey,
                            'isoWeekday' => $anchor->isoWeekday(),
                            'professionalId' => $prof->id,
                        ];
                        $profVisits = collect($board['visitingByDate'][$dateKey] ?? [])
                            ->where('professional_id', $prof->id);
                        $profBusy = collect($board['busyBlocks'])
                            ->where('date', $dateKey)
                            ->where('professional_id', $prof->id);
                    @endphp
                    <div
                        wire:key="pro-col-{{ $prof->id }}"
                        data-agenda-col="{{ $colMeta['colKey'] }}"
                        x-on:dragover="onColumnDragOver($event, @js($colMeta))"
                        x-on:drop="onColumnDrop($event, @js($colMeta))"
                        class="relative min-w-[200px] flex-1 border-r border-stark-border last:border-r-0 {{ $dayCfg['enabled'] ? 'bg-stark-surface' : 'bg-stark-surface2/80 schedule-block-stripes' }}"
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
                                            wire:click="openBookingAt('{{ $dateKey }}', '{{ $slotTime }}', {{ $prof->id }})"
                                            aria-label="Agendar cita con {{ $prof->user?->name ?? 'profesional' }} a las {{ $slotTime }}"
                                            class="w-full {{ $slotHeightClass }} text-left transition-colors hover:bg-stark-accent-bg/40 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-stark-brand {{ $isHourBottom ? 'border-b border-stark-border' : ($isHalfHourBottom ? 'border-b border-dashed border-stark-border/70' : '') }}"
                                        ></button>
                                    @else
                                        <div class="w-full {{ $slotHeightClass }} {{ $isHourBottom ? 'border-b border-stark-border' : ($isHalfHourBottom ? 'border-b border-dashed border-stark-border/70' : '') }}"></div>
                                    @endif
                                @endfor
                            @endfor
                        </div>

                        <div class="pointer-events-none absolute inset-0 grid grid-cols-12 agenda-rows-{{ $hoursCount }}">
                            @foreach ($profVisits as $visit)
                                <div
                                    wire:key="pro-visit-{{ $prof->id }}-{{ $visit['schedule']->id }}"
                                    class="agenda-rs-{{ $visit['row_start'] }} agenda-rn-{{ $visit['row_span'] }} col-span-12 border-l-4 border-stark-alt bg-stark-alt-bg/40 px-2 py-0.5 schedule-stripes"
                                >
                                    <span class="block truncate font-display text-[11px] font-bold text-stark-alt">
                                        Jornada {{ $visit['remaining_slots'] }}/{{ $visit['max_slots'] }} cupos
                                    </span>
                                </div>
                            @endforeach

                            @foreach ($profBusy as $block)
                                <div
                                    wire:key="pro-busy-{{ $block['id'] }}"
                                    class="agenda-rs-{{ $block['row_start'] }} agenda-rn-{{ $block['row_span'] }} col-span-12 m-0.5 rounded-sm border border-dashed border-stark-dark/60 bg-stark-surface2/90 px-2 py-0.5 schedule-block-stripes"
                                >
                                    <span class="block truncate font-mono text-[11px] text-stark-muted">
                                        Ocupado Gmail {{ $block['start_time'] }} - {{ $block['end_time'] }}
                                    </span>
                                </div>
                            @endforeach

                            @if ($showNow)
                                <div class="agenda-rs-{{ $nowRowStart }} agenda-rn-1 col-span-12 z-20 flex items-center">
                                    <span class="h-2.5 w-1 bg-stark-danger"></span>
                                    <div class="h-0.5 w-full bg-stark-danger"></div>
                                </div>
                            @endif

                            @foreach ($board['profLayouts'][$prof->id] ?? [] as $layout)
                                @include('partials.agenda.event-card', [
                                    'appointment' => $layout['appointment'],
                                    'rowStart' => $layout['row_start'],
                                    'rowSpan' => $layout['row_span'],
                                    'lane' => $layout['lane'],
                                    'laneCount' => $layout['lane_count'],
                                    'contextKey' => 'pro-'.$prof->id,
                                    'board' => $board,
                                    'tz' => $tz,
                                    'canReschedule' => $canReschedule,
                                ])
                            @endforeach

                            <template x-if="preview && preview.colKey === '{{ $colMeta['colKey'] }}'">
                                <div
                                    :class="`agenda-rs-${preview.rowStart} agenda-rn-${preview.rowSpan} col-span-12 z-30 m-0.5 rounded-sm border-2 px-2 py-1 text-[11px] font-bold shadow-brutal ${preview.status === 'bad' ? 'border-stark-danger bg-stark-danger-bg text-stark-danger' : (preview.status === 'warn' ? 'border-stark-accent bg-stark-accent-bg text-stark-dark' : 'border-stark-brand bg-stark-surface text-stark-dark')}`"
                                >
                                    <span class="font-mono tabular-nums" x-text="`${preview.startTime} - ${preview.endTime}`"></span>
                                </div>
                            </template>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</x-stark-card>
