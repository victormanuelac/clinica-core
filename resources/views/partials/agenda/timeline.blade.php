@php
    $anchor = $board['anchorDate'];
    $dateKey = $anchor->toDateString();
    $dayAppointments = $appointments
        ->filter(fn ($a) => $a->starts_at->setTimezone($tz)->toDateString() === $dateKey)
        ->sortBy('starts_at')
        ->values();
    $gaps = $board['timelineGaps'];
    $nowLocal = \Carbon\CarbonImmutable::now($tz);
    $isToday = $anchor->isSameDay($nowLocal);

    $timelineItems = [];
    foreach ($dayAppointments as $appt) {
        $timelineItems[] = [
            'sort' => $appt->starts_at->setTimezone($tz)->format('H:i').'-a-'.$appt->id,
            'time' => $appt->starts_at->setTimezone($tz)->format('H:i'),
            'type' => 'appointment',
            'appointment' => $appt,
        ];
    }
    foreach ($gaps as $idx => $gap) {
        $timelineItems[] = [
            'sort' => $gap['start'].'-g-'.$idx,
            'time' => $gap['start'],
            'type' => 'gap',
            'gap' => $gap,
        ];
    }
    if ($isToday) {
        $timelineItems[] = [
            'sort' => $nowLocal->format('H:i').'-now',
            'time' => $nowLocal->format('H:i'),
            'type' => 'now',
        ];
    }
    usort($timelineItems, static fn (array $a, array $b): int => strcmp($a['sort'], $b['sort']));
@endphp

<x-stark-card>
    <x-slot:header>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="font-display text-sm font-bold">
                Cronología · {{ ucfirst($anchor->locale('es')->translatedFormat('l d \\d\\e F Y')) }}
            </span>
            <span class="font-mono text-xs tabular-nums text-stark-border">
                {{ $dayAppointments->count() }} citas · {{ count($gaps) }} franjas libres
            </span>
        </div>
    </x-slot:header>

    <div class="space-y-3">
        @forelse ($timelineItems as $idx => $item)
            @if ($item['type'] === 'now')
                <div wire:key="tl-now" class="flex items-center gap-3 py-1">
                    <span class="font-mono text-xs font-bold tabular-nums text-stark-danger">{{ $item['time'] }}</span>
                    <div class="h-0.5 flex-1 bg-stark-danger"></div>
                    <x-status-badge variant="danger">Ahora</x-status-badge>
                </div>
            @elseif ($item['type'] === 'gap')
                <div
                    wire:key="tl-gap-{{ $dateKey }}-{{ $idx }}"
                    class="flex flex-wrap items-center justify-between gap-3 rounded-[6px] border-2 border-dashed border-stark-border bg-stark-bg/70 px-4 py-2.5"
                >
                    <div class="flex items-center gap-3">
                        <span class="font-mono text-xs font-bold tabular-nums text-stark-muted">
                            {{ $item['gap']['start'] }} - {{ $item['gap']['end'] }}
                        </span>
                        <span class="text-xs font-semibold text-stark-muted">
                            Hueco libre ({{ $item['gap']['duration_minutes'] }} min disponibles)
                        </span>
                    </div>

                    @can('create', \App\Models\Appointment::class)
                        <x-stark-button
                            type="button"
                            variant="white"
                            size="sm"
                            wire:click="openBookingAt('{{ $dateKey }}', '{{ $item['gap']['start'] }}')"
                        >
                            <flux:icon.plus class="size-3.5" />
                            Agendar aquí
                        </x-stark-button>
                    @endcan
                </div>
            @else
                @php
                    /** @var \App\Models\Appointment $appointment */
                    $appointment = $item['appointment'];
                    $isVisiting = $appointment->professional?->isVisitingSpecialist() ?? false;
                    $localStart = $appointment->starts_at->setTimezone($tz);
                    $localEnd = $appointment->ends_at->setTimezone($tz);
                @endphp
                <div
                    wire:key="tl-appt-{{ $appointment->id }}"
                    class="flex flex-col justify-between gap-3 rounded-[6px] border-2 border-stark-dark p-4 shadow-brutal-sm sm:flex-row sm:items-center {{ $isVisiting ? 'border-l-4 border-l-stark-alt bg-stark-alt-bg/50 schedule-stripes' : 'bg-stark-surface' }}"
                >
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-xs font-bold tabular-nums text-stark-dark">
                                {{ $localStart->format('H:i') }} - {{ $localEnd->format('H:i') }}
                            </span>
                            <span class="font-mono text-xs text-stark-muted">{{ $appointment->appointment_code }}</span>
                            <x-status-badge :variant="$appointment->status->badgeVariant()">
                                {{ $appointment->status->label() }}
                            </x-status-badge>
                            @if ($isVisiting)
                                <x-status-badge variant="alt">Visitante</x-status-badge>
                            @endif
                            @if ($appointment->google_event_id)
                                <x-status-badge variant="info">Gmail Sync</x-status-badge>
                            @endif
                        </div>

                        <p class="font-display text-sm font-bold text-stark-dark">
                            {{ $appointment->patient?->full_name_encrypted ?? 'Paciente' }}
                        </p>

                        <p class="text-xs text-stark-muted">
                            {{ $appointment->professional?->user?->name ?? 'Profesional' }} ({{ $appointment->professional?->specialty }})
                            @if ($appointment->consulting_room)
                                · {{ $appointment->consulting_room }}
                            @endif
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <x-stark-button
                            type="button"
                            variant="white"
                            size="sm"
                            wire:click="openDetail({{ $appointment->id }})"
                        >
                            Ver detalle
                        </x-stark-button>

                        @can('create', \App\Models\ClinicalEncounter::class)
                            @if ($appointment->status !== \App\Enums\AppointmentStatus::Cancelled)
                                <x-stark-button
                                    type="button"
                                    variant="brand"
                                    size="sm"
                                    wire:click="openClinicalEncounter({{ $appointment->id }})"
                                >
                                    Atender (HCE)
                                </x-stark-button>
                            @endif
                        @endcan
                    </div>
                </div>
            @endif
        @empty
            <div class="p-8 text-center text-sm text-stark-muted">
                No hay citas ni franjas programadas para la fecha seleccionada.
            </div>
        @endforelse
    </div>
</x-stark-card>
