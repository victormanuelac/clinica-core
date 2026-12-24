<?php

declare(strict_types=1);

namespace App\Services\Appointments;

use App\Contracts\Integrations\GoogleCalendarClientInterface;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\CalendarSync;
use App\Models\ClinicScheduleSetting;
use App\Models\HealthInvoice;
use App\Models\Professional;
use App\Models\SpecialistVisitSchedule;
use App\Support\Rips\ColombianBusinessCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Cache;
use Throwable;

class AgendaCalendarDataService
{
    public function __construct(
        private readonly GoogleCalendarClientInterface $calendarClient,
        private readonly ColombianBusinessCalendar $businessCalendar,
    ) {}

    /**
     * Calcula los carriles no superpuestos (lanes) y posiciones en filas de 5 minutos para un día.
     *
     * @param  iterable<int, Appointment>  $appointments
     * @return array<int, array{
     *     appointment: Appointment,
     *     start_min: int,
     *     end_min: int,
     *     row_start: int,
     *     row_span: int,
     *     lane: int,
     *     lane_count: int,
     * }>
     */
    public function layoutDayGrid(
        iterable $appointments,
        CarbonImmutable $localDate,
        int $gridStartHour,
        int $gridEndHour,
        string $timezone,
    ): array {
        $gridOrigin = $localDate->startOfDay()->setTime($gridStartHour, 0);
        $totalMinutes = max(60, ($gridEndHour - $gridStartHour) * 60);

        $items = [];

        foreach ($appointments as $appointment) {
            $localStart = $appointment->starts_at->setTimezone($timezone);
            $localEnd = $appointment->ends_at->setTimezone($timezone);

            if (! $localStart->isSameDay($localDate) && ! $localEnd->isSameDay($localDate)) {
                continue;
            }

            $startMin = max(0, min($totalMinutes - 5, (int) $gridOrigin->diffInMinutes($localStart, false)));
            $endMin = max($startMin + 15, min($totalMinutes, (int) $gridOrigin->diffInMinutes($localEnd, false)));

            $items[] = [
                'appointment' => $appointment,
                'start_min' => $startMin,
                'end_min' => $endMin,
                'row_start' => intdiv($startMin, 5) + 1,
                'row_span' => max(3, intdiv($endMin - $startMin, 5)),
                'lane' => 0,
                'lane_count' => 1,
            ];
        }

        usort($items, static function (array $a, array $b): int {
            if ($a['start_min'] !== $b['start_min']) {
                return $a['start_min'] <=> $b['start_min'];
            }

            return $a['end_min'] <=> $b['end_min'];
        });

        // Agrupar componentes conectados por superposición para calcular carriles exactos.
        $groups = [];
        $currentGroup = [];
        $groupEnd = -1;

        foreach ($items as $idx => $item) {
            if ($currentGroup === [] || $item['start_min'] < $groupEnd) {
                $currentGroup[] = $idx;
                $groupEnd = max($groupEnd, $item['end_min']);
            } else {
                $groups[] = $currentGroup;
                $currentGroup = [$idx];
                $groupEnd = $item['end_min'];
            }
        }

        if ($currentGroup !== []) {
            $groups[] = $currentGroup;
        }

        $lanesByIdx = [];
        $laneCountByIdx = [];

        foreach ($groups as $groupIndices) {
            $laneEnds = [];

            foreach ($groupIndices as $idx) {
                $placedLane = null;

                foreach ($laneEnds as $laneIndex => $laneEnd) {
                    if ($laneEnd <= $items[$idx]['start_min']) {
                        $placedLane = $laneIndex;
                        $laneEnds[$laneIndex] = $items[$idx]['end_min'];
                        break;
                    }
                }

                if ($placedLane === null) {
                    $placedLane = count($laneEnds);
                    $laneEnds[] = $items[$idx]['end_min'];
                }

                $lanesByIdx[$idx] = $placedLane;
            }

            $totalLanes = max(1, count($laneEnds));

            foreach ($groupIndices as $idx) {
                $laneCountByIdx[$idx] = $totalLanes;
            }
        }

        $result = [];

        foreach ($items as $idx => $item) {
            $result[] = [
                'appointment' => $item['appointment'],
                'start_min' => $item['start_min'],
                'end_min' => $item['end_min'],
                'row_start' => $item['row_start'],
                'row_span' => $item['row_span'],
                'lane' => $lanesByIdx[$idx] ?? 0,
                'lane_count' => $laneCountByIdx[$idx] ?? 1,
            ];
        }

        return $result;
    }

    /**
     * Consulta intervalos "Ocupado" externos en Google Calendar sin exponer PHI ni detener la agenda ante fallos.
     *
     * @param  EloquentCollection<int, Professional>  $professionals
     * @param  EloquentCollection<int, Appointment>  $appointments
     * @return array{
     *     blocks: array<int, array{
     *         id: string,
     *         professional_id: int,
     *         professional_name: string,
     *         date: string,
     *         start_time: string,
     *         end_time: string,
     *         start_min: int,
     *         row_start: int,
     *         row_span: int,
     *     }>,
     *     warnings: array<int, string>,
     * }
     */
    public function fetchGoogleBusyBlocks(
        EloquentCollection $professionals,
        EloquentCollection $appointments,
        CarbonImmutable $rangeStartLocal,
        CarbonImmutable $rangeEndLocal,
        int $gridStartHour,
        int $gridEndHour,
        string $timezone,
    ): array {
        $blocks = [];
        $warnings = [];
        $totalMinutes = max(60, ($gridEndHour - $gridStartHour) * 60);

        $syncedIntervalsByProfessional = [];

        foreach ($appointments as $appointment) {
            if ($appointment->google_event_id === null || $appointment->status === AppointmentStatus::Cancelled) {
                continue;
            }

            $syncedIntervalsByProfessional[$appointment->professional_id][] = [
                $appointment->starts_at->getTimestamp(),
                $appointment->ends_at->getTimestamp(),
            ];
        }

        $timeMinIso = $rangeStartLocal->utc()->toIso8601String();
        $timeMaxIso = $rangeEndLocal->utc()->toIso8601String();

        foreach ($professionals as $professional) {
            $sync = $professional->calendarSync;

            if (! $sync instanceof CalendarSync || ! $sync->canSync()) {
                continue;
            }

            $cacheKey = sprintf(
                'gcal_freebusy:%d:%s:%s',
                $sync->id,
                $rangeStartLocal->toDateString(),
                $rangeEndLocal->toDateString(),
            );

            try {
                /** @var array<int, array{start: string, end: string}> $rawIntervals */
                $rawIntervals = Cache::remember($cacheKey, 120, function () use ($sync, $timeMinIso, $timeMaxIso): array {
                    return $this->calendarClient->fetchBusyIntervals($sync, $timeMinIso, $timeMaxIso);
                });
            } catch (Throwable) {
                $warnings[] = sprintf(
                    'No fue posible consultar disponibilidad externa en Google Calendar para %s.',
                    $professional->user->name ?? 'un profesional',
                );

                continue;
            }

            foreach ($rawIntervals as $index => $slot) {
                $busyStart = CarbonImmutable::parse($slot['start'])->setTimezone($timezone);
                $busyEnd = CarbonImmutable::parse($slot['end'])->setTimezone($timezone);

                if ($this->matchesSyncedAppointment($busyStart->getTimestamp(), $busyEnd->getTimestamp(), $syncedIntervalsByProfessional[$professional->id] ?? [])) {
                    continue;
                }

                $cursor = $busyStart->startOfDay();
                $lastDay = $busyEnd->startOfDay();

                while ($cursor->lessThanOrEqualTo($lastDay)) {
                    $dayOrigin = $cursor->setTime($gridStartHour, 0);
                    $dayStart = $busyStart->greaterThan($dayOrigin) ? $busyStart : $dayOrigin;
                    $dayLimit = $cursor->setTime($gridEndHour, 0);
                    $dayEnd = $busyEnd->lessThan($dayLimit) ? $busyEnd : $dayLimit;

                    if ($dayEnd->greaterThan($dayStart)) {
                        $startMin = max(0, (int) $dayOrigin->diffInMinutes($dayStart, false));
                        $endMin = min($totalMinutes, (int) $dayOrigin->diffInMinutes($dayEnd, false));

                        if ($endMin > $startMin) {
                            $blocks[] = [
                                'id' => sprintf('gbusy-%d-%d-%s', $professional->id, $index, $cursor->toDateString()),
                                'professional_id' => $professional->id,
                                'professional_name' => $professional->user->name ?? 'Profesional',
                                'date' => $cursor->toDateString(),
                                'start_time' => $dayStart->format('H:i'),
                                'end_time' => $dayEnd->format('H:i'),
                                'start_min' => $startMin,
                                'row_start' => intdiv($startMin, 5) + 1,
                                'row_span' => max(3, intdiv($endMin - $startMin, 5)),
                            ];
                        }
                    }

                    $cursor = $cursor->addDay();
                }
            }
        }

        return [
            'blocks' => $blocks,
            'warnings' => $warnings,
        ];
    }

    /**
     * Proyecta las jornadas de especialistas visitantes que aplican sobre una fecha específica.
     *
     * @param  EloquentCollection<int, SpecialistVisitSchedule>  $schedules
     * @return array<int, array{
     *     schedule: SpecialistVisitSchedule,
     *     professional_id: int,
     *     professional_name: string,
     *     specialty: string,
     *     consulting_room: string|null,
     *     start_time: string,
     *     end_time: string,
     *     remaining_slots: int,
     *     max_slots: int,
     *     row_start: int,
     *     row_span: int,
     * }>
     */
    public function visitingBlocksForDate(
        EloquentCollection $schedules,
        CarbonImmutable $localDate,
        int $gridStartHour,
        int $gridEndHour,
    ): array {
        $totalMinutes = max(60, ($gridEndHour - $gridStartHour) * 60);
        $gridOrigin = $localDate->startOfDay()->setTime($gridStartHour, 0);
        $result = [];

        foreach ($schedules as $schedule) {
            if (! $this->scheduleAppliesToDate($schedule, $localDate)) {
                continue;
            }

            $startParts = explode(':', substr((string) $schedule->start_time, 0, 5));
            $endParts = explode(':', substr((string) $schedule->end_time, 0, 5));

            $blockStart = $localDate->setTime((int) $startParts[0], (int) ($startParts[1] ?? 0));
            $blockEnd = $localDate->setTime((int) $endParts[0], (int) ($endParts[1] ?? 0));

            $startMin = max(0, min($totalMinutes - 5, (int) $gridOrigin->diffInMinutes($blockStart, false)));
            $endMin = max($startMin + 15, min($totalMinutes, (int) $gridOrigin->diffInMinutes($blockEnd, false)));

            $occupiedCount = (int) ($schedule->getAttribute('active_appointments_count') ?? $schedule->occupiedSlotsCount());

            $result[] = [
                'schedule' => $schedule,
                'professional_id' => $schedule->professional_id,
                'professional_name' => $schedule->professional->user->name ?? 'Especialista',
                'specialty' => $schedule->professional->specialty ?? '',
                'consulting_room' => $schedule->consulting_room,
                'start_time' => $blockStart->format('H:i'),
                'end_time' => $blockEnd->format('H:i'),
                'remaining_slots' => max(0, $schedule->max_slots - $occupiedCount),
                'max_slots' => $schedule->max_slots,
                'row_start' => intdiv($startMin, 5) + 1,
                'row_span' => max(3, intdiv($endMin - $startMin, 5)),
            ];
        }

        return $result;
    }

    public function scheduleAppliesToDate(SpecialistVisitSchedule $schedule, CarbonImmutable $localDate): bool
    {
        $dateString = $localDate->toDateString();
        $startString = $schedule->start_date->toDateString();
        $endString = ($schedule->end_date ?? $schedule->start_date)->toDateString();

        if ($dateString < $startString || $dateString > $endString) {
            return false;
        }

        $rule = $schedule->recurrence_rule;

        if (! is_array($rule)) {
            return true;
        }

        if (is_array($rule['weekdays'] ?? null) && $rule['weekdays'] !== []) {
            $weekdays = array_values(array_filter(
                array_map(fn (mixed $day): ?int => $this->normalizeIsoWeekday($day), $rule['weekdays']),
                static fn (?int $day): bool => $day !== null,
            ));

            if ($weekdays !== [] && ! in_array($localDate->isoWeekday(), $weekdays, true)) {
                return false;
            }
        }

        if (is_array($rule['ordinals'] ?? null) && $rule['ordinals'] !== []) {
            $ordinals = array_values(array_filter(
                array_map(static fn (mixed $ordinal): ?int => is_numeric($ordinal) ? (int) $ordinal : null, $rule['ordinals']),
                static fn (?int $ordinal): bool => $ordinal !== null && $ordinal !== 0,
            ));

            if ($ordinals !== []) {
                $positiveOrdinal = intdiv($localDate->day - 1, 7) + 1;
                $negativeOrdinal = -(intdiv($localDate->daysInMonth - $localDate->day, 7) + 1);

                if (! in_array($positiveOrdinal, $ordinals, true) && ! in_array($negativeOrdinal, $ordinals, true)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function normalizeIsoWeekday(mixed $day): ?int
    {
        if (is_int($day)) {
            return $day >= 1 && $day <= 7 ? $day : null;
        }

        if (! is_string($day)) {
            return null;
        }

        $normalized = strtoupper(trim($day));

        if ($normalized !== '' && ctype_digit($normalized)) {
            $numeric = (int) $normalized;

            return $numeric >= 1 && $numeric <= 7 ? $numeric : null;
        }

        return match ($normalized) {
            'MO', 'MON', 'MONDAY', 'LUN' => 1,
            'TU', 'TUE', 'TUESDAY', 'MAR' => 2,
            'WE', 'WED', 'WEDNESDAY', 'MIE' => 3,
            'TH', 'THU', 'THURSDAY', 'JUE' => 4,
            'FR', 'FRI', 'FRIDAY', 'VIE' => 5,
            'SA', 'SAT', 'SATURDAY', 'SAB' => 6,
            'SU', 'SUN', 'SUNDAY', 'DOM' => 7,
            default => null,
        };
    }

    /**
     * Genera huecos libres cronológicos dentro de los turnos configurados de atención clínica.
     *
     * @param  iterable<int, Appointment>  $dayAppointments
     * @return array<int, array{start: string, end: string, duration_minutes: int}>
     */
    public function freeGapsForDay(
        ClinicScheduleSetting $settings,
        CarbonImmutable $localDate,
        iterable $dayAppointments,
        string $timezone,
    ): array {
        $dayConfig = $settings->hoursForIsoWeekday($localDate->isoWeekday());

        if (! $dayConfig['enabled']) {
            return [];
        }

        $busyIntervals = [];

        foreach ($dayAppointments as $appointment) {
            if ($appointment->status === AppointmentStatus::Cancelled) {
                continue;
            }

            $busyIntervals[] = [
                'start' => $appointment->starts_at->setTimezone($timezone),
                'end' => $appointment->ends_at->setTimezone($timezone),
            ];
        }

        usort($busyIntervals, static fn (array $a, array $b): int => $a['start']->getTimestamp() <=> $b['start']->getTimestamp());

        $minGap = max(15, $settings->slot_interval_minutes);
        $gaps = [];

        foreach ($dayConfig['shifts'] as $shift) {
            [$sh, $sm] = array_map('intval', explode(':', $shift['start']));
            [$eh, $em] = array_map('intval', explode(':', $shift['end']));

            $cursor = $localDate->setTime($sh, $sm);
            $shiftEnd = $localDate->setTime($eh, $em);

            foreach ($busyIntervals as $busy) {
                if ($busy['end']->lessThanOrEqualTo($cursor) || $busy['start']->greaterThanOrEqualTo($shiftEnd)) {
                    continue;
                }

                if ($busy['start']->greaterThan($cursor)) {
                    $minutes = (int) $cursor->diffInMinutes($busy['start'], false);

                    if ($minutes >= $minGap) {
                        $gaps[] = [
                            'start' => $cursor->format('H:i'),
                            'end' => $busy['start']->format('H:i'),
                            'duration_minutes' => $minutes,
                        ];
                    }
                }

                if ($busy['end']->greaterThan($cursor)) {
                    $cursor = $busy['end']->lessThan($shiftEnd) ? $busy['end'] : $shiftEnd;
                }
            }

            if ($shiftEnd->greaterThan($cursor)) {
                $minutes = (int) $cursor->diffInMinutes($shiftEnd, false);

                if ($minutes >= $minGap) {
                    $gaps[] = [
                        'start' => $cursor->format('H:i'),
                        'end' => $shiftEnd->format('H:i'),
                        'duration_minutes' => $minutes,
                    ];
                }
            }
        }

        return $gaps;
    }

    /**
     * Calcula los indicadores KPI y el porcentaje de ocupación del período visible.
     *
     * @param  EloquentCollection<int, Appointment>  $appointments
     * @return array{
     *     total: int,
     *     confirmed: int,
     *     pending: int,
     *     completed: int,
     *     no_show: int,
     *     cancelled: int,
     *     occupancy_pct: int,
     * }
     */
    public function computeKpis(
        EloquentCollection $appointments,
        ClinicScheduleSetting $settings,
        CarbonImmutable $rangeStartLocal,
        CarbonImmutable $rangeEndLocal,
        int $activeProfessionalsCount,
        string $timezone,
    ): array {
        $confirmed = 0;
        $pending = 0;
        $completed = 0;
        $noShow = 0;
        $cancelled = 0;
        $occupiedMinutes = 0;

        foreach ($appointments as $appointment) {
            match ($appointment->status) {
                AppointmentStatus::Confirmed => $confirmed++,
                AppointmentStatus::Scheduled, AppointmentStatus::Arrived, AppointmentStatus::InProgress => $pending++,
                AppointmentStatus::Completed => $completed++,
                AppointmentStatus::NoShow => $noShow++,
                AppointmentStatus::Cancelled => $cancelled++,
            };

            if ($appointment->status !== AppointmentStatus::Cancelled) {
                $occupiedMinutes += max(15, (int) $appointment->starts_at
                    ->setTimezone($timezone)
                    ->diffInMinutes($appointment->ends_at->setTimezone($timezone), false));
            }
        }

        $availableMinutesPerPro = 0;
        $cursor = $rangeStartLocal->startOfDay();
        $endDay = $rangeEndLocal->startOfDay();

        while ($cursor->lessThanOrEqualTo($endDay)) {
            $dayCfg = $settings->hoursForIsoWeekday($cursor->isoWeekday());

            if ($dayCfg['enabled']) {
                foreach ($dayCfg['shifts'] as $shift) {
                    [$sh, $sm] = array_map('intval', explode(':', $shift['start']));
                    [$eh, $em] = array_map('intval', explode(':', $shift['end']));
                    $availableMinutesPerPro += max(0, (($eh * 60) + $em) - (($sh * 60) + $sm));
                }
            }

            $cursor = $cursor->addDay();
        }

        $totalCapacity = max(1, $availableMinutesPerPro * max(1, $activeProfessionalsCount));
        $occupancyPct = min(100, (int) round(($occupiedMinutes / $totalCapacity) * 100));

        return [
            'total' => $appointments->count(),
            'confirmed' => $confirmed,
            'pending' => $pending,
            'completed' => $completed,
            'no_show' => $noShow,
            'cancelled' => $cancelled,
            'occupancy_pct' => $occupancyPct,
        ];
    }

    /**
     * Unifica citas, jornadas de especialistas visitantes y vencimientos de 22 días hábiles FEV-RIPS.
     *
     * @param  array<int, string>  $sources  ['appointments', 'visiting_schedules', 'rips_deadlines']
     * @return array<int, array{
     *     id: string,
     *     source: string,
     *     source_label: string,
     *     date: string,
     *     time_label: string,
     *     title: string,
     *     subtitle: string,
     *     badge_variant: string,
     *     badge_label: string,
     *     is_visiting: bool,
     *     route_url: string,
     * }>
     */
    public function unifiedCalendarEvents(
        CarbonImmutable $rangeStartLocal,
        CarbonImmutable $rangeEndLocal,
        array $sources,
        string $timezone,
    ): array {
        $events = [];

        if (in_array('appointments', $sources, true)) {
            $appointments = Appointment::query()
                ->with(['patient', 'professional.user'])
                ->whereBetween('starts_at', [
                    $rangeStartLocal->startOfDay()->utc(),
                    $rangeEndLocal->endOfDay()->utc(),
                ])
                ->orderBy('starts_at')
                ->get();

            foreach ($appointments as $appointment) {
                $localStart = $appointment->starts_at->setTimezone($timezone);
                $localEnd = $appointment->ends_at->setTimezone($timezone);
                $isVisiting = $appointment->professional?->isVisitingSpecialist() ?? false;

                $events[] = [
                    'id' => 'appt-'.$appointment->id,
                    'source' => 'appointments',
                    'source_label' => 'Cita médica',
                    'date' => $localStart->toDateString(),
                    'time_label' => sprintf('%s - %s', $localStart->format('H:i'), $localEnd->format('H:i')),
                    'title' => sprintf(
                        '%s · %s',
                        $appointment->appointment_code,
                        $appointment->patient->full_name_encrypted ?? 'Paciente',
                    ),
                    'subtitle' => sprintf(
                        '%s (%s)%s',
                        $appointment->professional->user->name ?? 'Profesional',
                        $appointment->professional->specialty ?? 'Consulta',
                        $appointment->consulting_room ? ' · '.$appointment->consulting_room : '',
                    ),
                    'badge_variant' => $appointment->status->badgeVariant(),
                    'badge_label' => $appointment->status->label(),
                    'is_visiting' => $isVisiting,
                    'route_url' => route('agenda.index', ['vista' => 'calendar', 'periodo' => 'day', 'fecha' => $localStart->toDateString()]),
                ];
            }
        }

        if (in_array('visiting_schedules', $sources, true)) {
            $schedules = SpecialistVisitSchedule::query()
                ->with('professional.user')
                ->withCount(['appointments as active_appointments_count' => static fn ($q) => $q->active()])
                ->whereDate('start_date', '<=', $rangeEndLocal->toDateString())
                ->where(function ($query) use ($rangeStartLocal): void {
                    $query->whereDate('end_date', '>=', $rangeStartLocal->toDateString())
                        ->orWhere(function ($inner) use ($rangeStartLocal): void {
                            $inner->whereNull('end_date')
                                ->whereDate('start_date', '>=', $rangeStartLocal->toDateString());
                        });
                })
                ->orderBy('start_date')
                ->get();

            foreach ($schedules as $schedule) {
                $cursor = $schedule->start_date->greaterThan($rangeStartLocal->startOfDay())
                    ? $schedule->start_date
                    : $rangeStartLocal->startOfDay();
                $end = ($schedule->end_date ?? $schedule->start_date)->lessThan($rangeEndLocal->startOfDay())
                    ? ($schedule->end_date ?? $schedule->start_date)
                    : $rangeEndLocal->startOfDay();

                while ($cursor->lessThanOrEqualTo($end)) {
                    if ($this->scheduleAppliesToDate($schedule, $cursor)) {
                        $occupied = (int) ($schedule->getAttribute('active_appointments_count') ?? 0);
                        $events[] = [
                            'id' => sprintf('visit-%d-%s', $schedule->id, $cursor->toDateString()),
                            'source' => 'visiting_schedules',
                            'source_label' => 'Especialista visitante',
                            'date' => $cursor->toDateString(),
                            'time_label' => sprintf('%s - %s', substr((string) $schedule->start_time, 0, 5), substr((string) $schedule->end_time, 0, 5)),
                            'title' => sprintf(
                                'Jornada %s (%d/%d cupos)',
                                $schedule->professional->user->name ?? 'Especialista',
                                max(0, $schedule->max_slots - $occupied),
                                $schedule->max_slots,
                            ),
                            'subtitle' => trim(sprintf(
                                '%s%s',
                                $schedule->professional->specialty ?? 'Especialidad',
                                $schedule->consulting_room ? ' · '.$schedule->consulting_room : '',
                            )),
                            'badge_variant' => $schedule->status->badgeVariant(),
                            'badge_label' => $schedule->status->label(),
                            'is_visiting' => true,
                            'route_url' => route('professionals.index', ['tab' => 'jornadas']),
                        ];
                    }

                    $cursor = $cursor->addDay();
                }
            }
        }

        if (in_array('rips_deadlines', $sources, true)) {
            $invoices = HealthInvoice::query()
                ->with(['payerContract', 'ripsTransmissions'])
                ->whereNotNull('due_radication_date')
                ->whereBetween('due_radication_date', [
                    $rangeStartLocal->toDateString(),
                    $rangeEndLocal->toDateString(),
                ])
                ->orderBy('due_radication_date')
                ->get();

            foreach ($invoices as $invoice) {
                $dueDate = $invoice->due_radication_date;

                if (! $dueDate instanceof CarbonImmutable) {
                    continue;
                }

                $semaphore = $this->businessCalendar->semaphoreStatus($dueDate);

                $events[] = [
                    'id' => 'rips-due-'.$invoice->id,
                    'source' => 'rips_deadlines',
                    'source_label' => 'Vencimiento MUV 22 d.h.',
                    'date' => $dueDate->toDateString(),
                    'time_label' => 'Plazo legal MUV',
                    'title' => sprintf(
                        'Factura %s · %s',
                        $invoice->invoice_number,
                        $invoice->payerContract->payer_name ?? 'Pagador EPS',
                    ),
                    'subtitle' => sprintf(
                        'CUCON: %s · Valor COP %s',
                        $invoice->payerContract->cucon_code ?? 'N/D',
                        number_format((float) $invoice->total_amount, 0, ',', '.'),
                    ),
                    'badge_variant' => $semaphore['badge_variant'],
                    'badge_label' => $semaphore['label'],
                    'is_visiting' => false,
                    'route_url' => route('rips.index'),
                ];
            }
        }

        usort($events, static function (array $a, array $b): int {
            if ($a['date'] !== $b['date']) {
                return strcmp($a['date'], $b['date']);
            }

            return strcmp($a['time_label'], $b['time_label']);
        });

        return $events;
    }

    /**
     * @param  array<int, array{0: int, 1: int}>  $syncedIntervals
     */
    private function matchesSyncedAppointment(int $busyStart, int $busyEnd, array $syncedIntervals): bool
    {
        foreach ($syncedIntervals as [$apptStart, $apptEnd]) {
            if (abs($busyStart - $apptStart) <= 60 && abs($busyEnd - $apptEnd) <= 60) {
                return true;
            }
        }

        return false;
    }
}
