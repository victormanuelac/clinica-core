@php
    $anchor = $board['anchorDate'];
    $monthWeeks = $board['monthWeeks'];
    $nowLocal = \Carbon\CarbonImmutable::now($tz);
    $appointmentsByDate = $appointments->groupBy(fn ($a) => $a->starts_at->setTimezone($tz)->toDateString());
    $maxDailyRef = max(4, $this->filteredProfessionals->count() * 8);
@endphp

<x-stark-card contentClass="p-0 overflow-x-auto">
    <x-slot:header>
        <div class="flex items-center justify-between gap-2">
            <span class="font-display text-sm font-bold">Mes · {{ $board['periodLabel'] }}</span>
            <span class="text-xs text-stark-border">Haz clic en cualquier día para abrir su grilla horaria</span>
        </div>
    </x-slot:header>

    <div class="min-w-[700px]">
        <div class="grid grid-cols-7 border-b-2 border-stark-dark bg-stark-surface2">
            @foreach (['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'] as $dayName)
                <div class="border-r border-stark-border px-3 py-2 font-display text-xs font-bold text-stark-dark last:border-r-0">
                    {{ $dayName }}
                </div>
            @endforeach
        </div>

        <div class="divide-y divide-stark-border">
            @foreach ($monthWeeks as $week)
                <div class="grid grid-cols-7 divide-x divide-stark-border">
                    @foreach ($week as $day)
                        @php
                            $dayKey = $day->toDateString();
                            $inMonth = $day->month === $anchor->month;
                            $isToday = $day->isSameDay($nowLocal);
                            $dayCfg = $settings->hoursForIsoWeekday($day->isoWeekday());
                            $dayAppts = $appointmentsByDate->get($dayKey, collect());
                            $activeCount = $dayAppts->filter(fn ($a) => $a->status !== \App\Enums\AppointmentStatus::Cancelled)->count();
                            $occStep = min(100, (int) (round((($activeCount / $maxDailyRef) * 100) / 5) * 5));
                            $visitCount = count($board['visitingByDate'][$dayKey] ?? []);
                        @endphp
                        <div
                            wire:key="month-cell-{{ $dayKey }}"
                            class="flex min-h-32 flex-col justify-between p-2 {{ ! $inMonth ? 'bg-stark-surface2/50 text-stark-muted' : ($dayCfg['enabled'] ? 'bg-stark-surface' : 'bg-stark-surface2/70 schedule-block-stripes') }} {{ $isToday ? 'ring-2 ring-inset ring-stark-brand' : '' }}"
                        >
                            <div>
                                <div class="flex items-center justify-between gap-1">
                                    <button
                                        type="button"
                                        wire:click="openDay('{{ $dayKey }}')"
                                        class="rounded-xs px-1.5 py-0.5 font-display text-xs font-bold transition-colors hover:bg-stark-brand hover:text-stark-surface focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark {{ $isToday ? 'bg-stark-brand text-stark-surface' : 'text-stark-dark' }}"
                                    >
                                        {{ $day->day }}
                                    </button>
                                    @if ($visitCount > 0)
                                        <x-status-badge variant="alt">Visitante</x-status-badge>
                                    @endif
                                </div>

                                <div class="mt-2 space-y-1">
                                    @foreach ($dayAppts->take(3) as $appt)
                                        @php
                                            $tone = $board['professionalTones'][$appt->professional_id] ?? ['card' => 'bg-stark-surface2 text-stark-dark'];
                                            $isVisit = $appt->professional?->isVisitingSpecialist() ?? false;
                                        @endphp
                                        <button
                                            type="button"
                                            wire:key="month-chip-{{ $appt->id }}"
                                            wire:click="openDetail({{ $appt->id }})"
                                            class="flex w-full items-center gap-1 rounded-xs border border-stark-dark px-1.5 py-0.5 text-left text-[11px] font-semibold transition-colors hover:bg-stark-bg focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-brand {{ $tone['card'] }} {{ $isVisit ? 'schedule-stripes' : '' }}"
                                        >
                                            <span class="font-mono tabular-nums">{{ $appt->starts_at->setTimezone($tz)->format('H:i') }}</span>
                                            <span class="truncate">{{ $appt->patient?->full_name_encrypted ?? $appt->appointment_code }}</span>
                                        </button>
                                    @endforeach

                                    @if ($dayAppts->count() > 3)
                                        <button
                                            type="button"
                                            wire:click="openDay('{{ $dayKey }}')"
                                            class="w-full text-left font-display text-[11px] font-bold text-stark-brand hover:underline focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark"
                                        >
                                            +{{ $dayAppts->count() - 3 }} más
                                        </button>
                                    @endif
                                </div>
                            </div>

                            @if ($activeCount > 0)
                                <div class="mt-2 pt-1">
                                    <div class="h-1.5 w-full overflow-hidden rounded-xs border border-stark-dark bg-stark-surface2">
                                        <div class="h-full bg-stark-secondary occ-w-{{ $occStep }}"></div>
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>
</x-stark-card>
