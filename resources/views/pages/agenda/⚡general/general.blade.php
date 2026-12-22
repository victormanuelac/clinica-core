@php
    $data = $this->calendarData;
    $events = $data['events'];
    $counts = $data['counts'];
    $anchor = $data['anchorDate'];
    $nowLocal = \Carbon\CarbonImmutable::now($this->displayTimezone());
    $eventsByDate = collect($events)->groupBy('date');
@endphp

<section class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            {{-- unslop-anything-ignore heavy-weight --}}
            <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">Calendario general y vencimientos</h1>
            <p class="mt-1 text-sm text-stark-muted">
                Consolidado mensual de citas médicas, jornadas de especialistas visitantes y plazos legales de 22 días hábiles FEV-RIPS
            </p>
        </div>

        <x-stark-button :href="route('agenda.index')" variant="white" wire:navigate>
            <flux:icon.arrow-left class="size-4" />
            Ir a Agenda clínica
        </x-stark-button>
    </div>

    {{-- KPIs consolidados --}}
    <div class="grid gap-3 sm:grid-cols-3">
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface px-4 py-3 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-muted">Citas médicas del mes</p>
            <p class="mt-0.5 font-display text-2xl font-bold tabular-nums text-stark-dark">{{ $counts['appointments'] }}</p>
        </div>
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-alt-bg px-4 py-3 shadow-brutal-sm schedule-stripes">
            <p class="text-xs font-medium text-stark-alt">Jornadas de visitantes</p>
            <p class="mt-0.5 font-display text-2xl font-bold tabular-nums text-stark-dark">{{ $counts['visiting_schedules'] }}</p>
        </div>
        @if ($this->canViewRips)
            <div class="rounded-[6px] border-2 border-stark-dark bg-stark-danger-bg px-4 py-3 shadow-brutal-sm">
                <p class="text-xs font-medium text-stark-danger">Vencimientos MUV (22 días hábiles)</p>
                <p class="mt-0.5 font-display text-2xl font-bold tabular-nums text-stark-dark">{{ $counts['rips_deadlines'] }}</p>
            </div>
        @endif
    </div>

    {{-- Barra de controles y fuentes --}}
    <x-stark-card contentClass="p-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex flex-wrap items-center gap-2">
                <x-stark-button type="button" variant="white" size="sm" wire:click="goToday">Hoy</x-stark-button>
                <x-stark-button type="button" variant="white" size="sm" wire:click="navigateMonth(-1)" aria-label="Mes anterior">
                    <flux:icon.chevron-left class="size-4" />
                </x-stark-button>
                <x-stark-button type="button" variant="white" size="sm" wire:click="navigateMonth(1)" aria-label="Mes siguiente">
                    <flux:icon.chevron-right class="size-4" />
                </x-stark-button>
                <span class="ml-1 font-display text-base font-bold text-stark-dark">{{ $data['monthLabel'] }}</span>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <label class="inline-flex cursor-pointer items-center gap-2 rounded-sm border-2 border-stark-border bg-stark-surface px-3 py-1.5 text-xs font-semibold text-stark-dark">
                    <input type="checkbox" wire:model.live="showAppointments" class="h-4 w-4 rounded-xs border-2 border-stark-dark text-stark-brand" />
                    <span>Citas</span>
                </label>

                <label class="inline-flex cursor-pointer items-center gap-2 rounded-sm border-2 border-stark-border bg-stark-alt-bg px-3 py-1.5 text-xs font-semibold text-stark-alt">
                    <input type="checkbox" wire:model.live="showVisitingSchedules" class="h-4 w-4 rounded-xs border-2 border-stark-dark text-stark-alt" />
                    <span>Visitantes</span>
                </label>

                @if ($this->canViewRips)
                    <label class="inline-flex cursor-pointer items-center gap-2 rounded-sm border-2 border-stark-border bg-stark-danger-bg px-3 py-1.5 text-xs font-semibold text-stark-danger">
                        <input type="checkbox" wire:model.live="showRipsDeadlines" class="h-4 w-4 rounded-xs border-2 border-stark-dark text-stark-danger" />
                        <span>Vencimientos 22 d.h. MUV</span>
                    </label>
                @endif

                <div class="inline-flex rounded-[6px] border-2 border-stark-dark bg-stark-surface2 p-0.5 shadow-brutal-sm">
                    <button
                        type="button"
                        wire:click="$set('view', 'month')"
                        class="rounded-xs px-3 py-1 font-display text-xs font-bold {{ $view === 'month' ? 'bg-stark-dark text-stark-surface' : 'text-stark-text hover:bg-stark-surface' }}"
                    >
                        Mensual
                    </button>
                    <button
                        type="button"
                        wire:click="$set('view', 'list')"
                        class="rounded-xs px-3 py-1 font-display text-xs font-bold {{ $view === 'list' ? 'bg-stark-dark text-stark-surface' : 'text-stark-text hover:bg-stark-surface' }}"
                    >
                        Lista cronológica
                    </button>
                </div>
            </div>
        </div>
    </x-stark-card>

    @if ($view === 'month')
        <x-stark-card contentClass="p-0 overflow-x-auto">
            <div class="min-w-[740px]">
                <div class="grid grid-cols-7 border-b-2 border-stark-dark bg-stark-surface2">
                    @foreach (['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'] as $dayLabel)
                        <div class="border-r border-stark-border px-3 py-2 font-display text-xs font-bold text-stark-dark last:border-r-0">
                            {{ $dayLabel }}
                        </div>
                    @endforeach
                </div>

                <div class="divide-y divide-stark-border">
                    @foreach ($data['monthWeeks'] as $week)
                        <div class="grid grid-cols-7 divide-x divide-stark-border">
                            @foreach ($week as $day)
                                @php
                                    $dayKey = $day->toDateString();
                                    $inMonth = $day->month === $anchor->month;
                                    $isToday = $day->isSameDay($nowLocal);
                                    $dayItems = $eventsByDate->get($dayKey, collect());
                                @endphp
                                <div wire:key="gen-day-{{ $dayKey }}" class="min-h-32 p-2 {{ $inMonth ? 'bg-stark-surface' : 'bg-stark-surface2/60 text-stark-muted' }} {{ $isToday ? 'ring-2 ring-inset ring-stark-brand' : '' }}">
                                    <div class="flex items-center justify-between">
                                        <span class="rounded-xs px-1.5 py-0.5 font-display text-xs font-bold {{ $isToday ? 'bg-stark-brand text-stark-surface' : 'text-stark-dark' }}">
                                            {{ $day->day }}
                                        </span>
                                        @if ($dayItems->isNotEmpty())
                                            <span class="font-mono text-[11px] font-semibold tabular-nums text-stark-muted">{{ $dayItems->count() }}</span>
                                        @endif
                                    </div>

                                    <div class="mt-2 space-y-1">
                                        @foreach ($dayItems->take(4) as $event)
                                            @php
                                                $chipColor = match ($event['source']) {
                                                    'rips_deadlines' => 'border-stark-danger bg-stark-danger-bg text-stark-danger',
                                                    'visiting_schedules' => 'border-stark-alt bg-stark-alt-bg text-stark-alt schedule-stripes',
                                                    default => 'border-stark-dark bg-stark-surface2 text-stark-dark',
                                                };
                                            @endphp
                                            <a
                                                wire:key="gen-chip-{{ $event['id'] }}"
                                                href="{{ $event['route_url'] }}"
                                                wire:navigate
                                                class="block truncate rounded-xs border px-1.5 py-0.5 text-[11px] font-semibold transition-colors hover:bg-stark-bg focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark {{ $chipColor }}"
                                                title="{{ $event['title'] }} · {{ $event['subtitle'] }}"
                                            >
                                                {{ $event['title'] }}
                                            </a>
                                        @endforeach

                                        @if ($dayItems->count() > 4)
                                            <p class="font-display text-[11px] font-bold text-stark-brand">
                                                +{{ $dayItems->count() - 4 }} eventos
                                            </p>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
        </x-stark-card>
    @else
        <x-stark-card contentClass="p-0">
            <div class="divide-y divide-stark-border bg-stark-surface">
                @forelse ($events as $event)
                    <div
                        wire:key="gen-row-{{ $event['id'] }}"
                        class="flex flex-col justify-between gap-3 p-4 sm:flex-row sm:items-center {{ $event['is_visiting'] ? 'schedule-stripes bg-stark-alt-bg/40' : '' }}"
                    >
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-bold tabular-nums text-stark-dark">{{ $event['date'] }}</span>
                                <span class="font-mono text-xs text-stark-muted">{{ $event['time_label'] }}</span>
                                <x-status-badge :variant="$event['badge_variant']">
                                    {{ $event['badge_label'] }}
                                </x-status-badge>
                                <span class="text-xs font-semibold text-stark-muted">{{ $event['source_label'] }}</span>
                            </div>
                            <p class="font-display text-sm font-bold text-stark-dark">{{ $event['title'] }}</p>
                            <p class="text-xs text-stark-muted">{{ $event['subtitle'] }}</p>
                        </div>

                        <x-stark-button :href="$event['route_url']" variant="white" size="sm" wire:navigate>
                            Abrir módulo
                        </x-stark-button>
                    </div>
                @empty
                    <div class="p-8 text-center text-sm text-stark-muted">
                        No hay eventos clínicos ni vencimientos MUV registrados para este mes.
                    </div>
                @endforelse
            </div>
        </x-stark-card>
    @endif
</section>
