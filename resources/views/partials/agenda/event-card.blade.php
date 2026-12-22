@php
    /** @var \App\Models\Appointment $appointment */
    $isVisiting = $appointment->professional?->isVisitingSpecialist() ?? false;
    $localStart = $appointment->starts_at->setTimezone($tz);
    $localEnd = $appointment->ends_at->setTimezone($tz);
    $tone = $board['professionalTones'][$appointment->professional_id] ?? [
        'card' => 'bg-stark-surface2 text-stark-dark',
        'dot' => 'bg-stark-brand',
        'border' => 'border-l-stark-brand',
    ];

    $statusClasses = match ($appointment->status) {
        \App\Enums\AppointmentStatus::Scheduled => 'border-dashed border-2 border-stark-dark',
        \App\Enums\AppointmentStatus::Confirmed => 'border-solid border-2 border-stark-dark shadow-brutal-sm',
        \App\Enums\AppointmentStatus::Arrived, \App\Enums\AppointmentStatus::InProgress => 'border-solid border-2 border-stark-dark bg-stark-accent-bg shadow-brutal-sm',
        \App\Enums\AppointmentStatus::Completed => 'border-solid border-2 border-stark-border bg-stark-surface2 opacity-85',
        \App\Enums\AppointmentStatus::NoShow => 'border-dashed border-2 border-stark-danger bg-stark-danger-bg',
        \App\Enums\AppointmentStatus::Cancelled => 'border-solid border-2 border-stark-border bg-stark-surface2 line-through opacity-55',
    };

    $effectiveLanes = min(4, max(1, (int) $laneCount));
    if ($laneCount === 6) {
        $effectiveLanes = 6;
    }
    $effectiveLane = $lane % $effectiveLanes;
    $laneClass = sprintf('agenda-lane-%d-of-%d', $effectiveLane, $effectiveLanes);
    $isMovable = $canReschedule && ! in_array($appointment->status, [\App\Enums\AppointmentStatus::Completed, \App\Enums\AppointmentStatus::Cancelled], true);
@endphp

<button
    type="button"
    wire:key="grid-appt-{{ $contextKey }}-{{ $appointment->id }}"
    wire:click="openDetail({{ $appointment->id }})"
    @if ($isMovable)
        draggable="true"
        x-on:dragstart="onDragStart($event, {{ $appointment->id }})"
        x-on:dragend="onDragEnd()"
    @endif
    aria-label="Cita {{ $appointment->appointment_code }}, {{ $localStart->format('H:i') }} a {{ $localEnd->format('H:i') }}, {{ $appointment->patient?->full_name_encrypted ?? 'Paciente' }}"
    class="pointer-events-auto relative z-10 m-0.5 flex flex-col justify-between overflow-hidden rounded-sm px-1.5 py-1 text-left transition-colors focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-brand agenda-rs-{{ $rowStart }} agenda-rn-{{ $rowSpan }} {{ $laneClass }} {{ $tone['card'] }} {{ $statusClasses }} {{ $isVisiting ? 'schedule-stripes border-l-4 border-l-stark-alt' : 'border-l-4 '.$tone['border'] }} {{ $isMovable ? 'cursor-grab active:cursor-grabbing' : 'cursor-pointer' }}"
>
    <div class="flex items-center justify-between gap-1 leading-tight">
        <span class="truncate font-mono text-[11px] font-bold tabular-nums text-stark-dark">
            {{ $localStart->format('H:i') }}
            @if ($appointment->status === \App\Enums\AppointmentStatus::Completed)
                ✓
            @elseif ($appointment->status === \App\Enums\AppointmentStatus::NoShow)
                ✕
            @endif
        </span>
        @if ($appointment->google_event_id)
            <span class="shrink-0 font-mono text-[11px] font-semibold text-stark-info" title="Sincronizada con Google Calendar">G</span>
        @endif
    </div>

    <p class="truncate font-display text-xs font-bold leading-tight text-stark-dark">
        {{ $appointment->patient?->full_name_encrypted ?? 'Paciente' }}
    </p>

    @if ($rowSpan >= 6)
        <p class="truncate text-[11px] leading-tight text-stark-muted">
            {{ $appointment->professional?->user?->name ?? 'Profesional' }}
            @if ($appointment->consulting_room)
                · {{ $appointment->consulting_room }}
            @endif
        </p>
    @endif
</button>
