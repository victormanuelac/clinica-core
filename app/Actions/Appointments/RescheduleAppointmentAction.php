<?php

declare(strict_types=1);

namespace App\Actions\Appointments;

use App\Actions\Audit\RecordAuditLogAction;
use App\Contracts\Integrations\GoogleCalendarClientInterface;
use App\Enums\AppointmentStatus;
use App\Enums\AuditAction;
use App\Jobs\Appointments\SyncAppointmentToGoogleCalendarJob;
use App\Models\Appointment;
use App\Models\CalendarSync;
use App\Models\ClinicScheduleSetting;
use App\Models\Professional;
use App\Models\SpecialistVisitSchedule;
use App\Models\User;
use App\Services\Appointments\AgendaCalendarDataService;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

readonly class RescheduleAppointmentAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
        private AgendaCalendarDataService $calendarData,
        private GoogleCalendarClientInterface $googleCalendar,
    ) {}

    /**
     * @param  array{
     *     starts_at: string,
     *     ends_at: string,
     *     professional_id?: int|null,
     *     consulting_room?: string|null,
     * }  $data
     */
    public function handle(Appointment $appointment, array $data, User $actor): Appointment
    {
        $tenant = $this->tenantContext->get();

        if ($tenant === null || $appointment->tenant_id !== $tenant->id) {
            throw new RuntimeException('No hay clínica activa válida para reprogramar la cita.');
        }

        $localStart = CarbonImmutable::parse($data['starts_at'], $tenant->timezone);
        $localEnd = CarbonImmutable::parse($data['ends_at'], $tenant->timezone);
        $startsAt = $localStart->utc();
        $endsAt = $localEnd->utc();

        if ($endsAt->lessThanOrEqualTo($startsAt)) {
            throw ValidationException::withMessages([
                'ends_at' => 'La hora de finalización debe ser posterior a la hora de inicio.',
            ]);
        }

        $preTargetProfessionalId = ($data['professional_id'] ?? null) !== null
            ? (int) $data['professional_id']
            : $appointment->professional_id;

        $preProfessional = Professional::query()
            ->with('calendarSync')
            ->active()
            ->find($preTargetProfessionalId);

        $calendarSync = $preProfessional?->calendarSync;

        // Verificar Google Calendar freeBusy ANTES de abrir DB::transaction() para no retener locks durante llamadas HTTP.
        if ($preProfessional instanceof Professional && $calendarSync instanceof CalendarSync && $calendarSync->canSync()) {
            try {
                $busyIntervals = $this->googleCalendar->fetchBusyIntervals(
                    $calendarSync,
                    $startsAt->toIso8601String(),
                    $endsAt->toIso8601String(),
                );

                foreach ($busyIntervals as $interval) {
                    $busyStart = CarbonImmutable::parse($interval['start'])->utc();
                    $busyEnd = CarbonImmutable::parse($interval['end'])->utc();

                    $matchesCurrentSlot = $appointment->professional_id === $preProfessional->id
                        && abs($busyStart->diffInSeconds($appointment->starts_at, false)) <= 60
                        && abs($busyEnd->diffInSeconds($appointment->ends_at, false)) <= 60;

                    if (! $matchesCurrentSlot && $busyStart->lt($endsAt) && $busyEnd->gt($startsAt)) {
                        throw ValidationException::withMessages([
                            'starts_at' => 'El profesional tiene un bloqueo ocupado en Google Calendar en ese horario.',
                        ]);
                    }
                }
            } catch (ValidationException $validationException) {
                throw $validationException;
            } catch (Throwable) {
                // Degradación controlada si Google Calendar falla temporalmente.
            }
        }

        return DB::transaction(function () use ($appointment, $data, $actor, $tenant, $localStart, $localEnd, $startsAt, $endsAt): Appointment {
            $locked = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);

            if (in_array($locked->status, [AppointmentStatus::Completed, AppointmentStatus::Cancelled], true)) {
                throw ValidationException::withMessages([
                    'starts_at' => 'No es posible reprogramar una cita que ya fue atendida o cancelada.',
                ]);
            }

            $targetProfessionalId = ($data['professional_id'] ?? null) !== null
                ? (int) $data['professional_id']
                : $locked->professional_id;

            $professional = Professional::query()
                ->with('calendarSync')
                ->active()
                ->lockForUpdate()
                ->findOrFail($targetProfessionalId);

            if ($locked->visit_schedule_id !== null) {
                $schedule = SpecialistVisitSchedule::query()
                    ->lockForUpdate()
                    ->find($locked->visit_schedule_id);

                if ($schedule instanceof SpecialistVisitSchedule) {
                    if ($schedule->professional_id !== $professional->id) {
                        throw ValidationException::withMessages([
                            'professional_id' => 'Las citas vinculadas a una jornada de especialista visitante no pueden reasignarse a otro profesional.',
                        ]);
                    }

                    $localDate = $localStart->startOfDay();
                    $localDateStr = $localDate->toDateString();
                    $startDateStr = $schedule->start_date->toDateString();
                    $endDateStr = ($schedule->end_date ?? $schedule->start_date)->toDateString();

                    if ($localDateStr < $startDateStr || $localDateStr > $endDateStr) {
                        throw ValidationException::withMessages([
                            'starts_at' => 'La nueva fecha queda por fuera del rango autorizado para la jornada del especialista visitante.',
                        ]);
                    }

                    if (! $this->calendarData->scheduleAppliesToDate($schedule, $localDate)) {
                        throw ValidationException::withMessages([
                            'starts_at' => 'La nueva fecha no corresponde a la recurrencia autorizada de la jornada del especialista visitante.',
                        ]);
                    }

                    $scheduleStartHm = substr((string) $schedule->start_time, 0, 5);
                    $scheduleEndHm = substr((string) $schedule->end_time, 0, 5);

                    if ($localStart->format('H:i') < $scheduleStartHm || $localEnd->format('H:i') > $scheduleEndHm) {
                        throw ValidationException::withMessages([
                            'starts_at' => 'El nuevo horario queda fuera de la franja autorizada para la jornada del especialista visitante.',
                        ]);
                    }

                    $occupied = Appointment::query()
                        ->where('visit_schedule_id', $schedule->id)
                        ->active()
                        ->where('id', '!=', $locked->id)
                        ->whereBetween('starts_at', [
                            $localDate->startOfDay()->utc(),
                            $localDate->endOfDay()->utc(),
                        ])
                        ->lockForUpdate()
                        ->count();

                    if ($occupied >= $schedule->max_slots) {
                        throw ValidationException::withMessages([
                            'starts_at' => 'No quedan cupos disponibles en la fecha seleccionada de esta jornada de especialista visitante.',
                        ]);
                    }
                }
            }

            $consultingRoom = array_key_exists('consulting_room', $data)
                ? (trim((string) $data['consulting_room']) !== '' ? trim((string) $data['consulting_room']) : null)
                : $locked->consulting_room;

            $settings = ClinicScheduleSetting::resolveForCurrentTenant($tenant->id);

            if (! $settings->allow_double_booking) {
                $hasOverlap = Appointment::query()
                    ->where('professional_id', $professional->id)
                    ->active()
                    ->where('id', '!=', $locked->id)
                    ->where('starts_at', '<', $endsAt)
                    ->where('ends_at', '>', $startsAt)
                    ->lockForUpdate()
                    ->exists();

                if ($hasOverlap) {
                    throw ValidationException::withMessages([
                        'starts_at' => 'El profesional ya tiene otra cita programada que se cruza con ese horario.',
                    ]);
                }

                if ($consultingRoom !== null) {
                    $roomOverlap = Appointment::query()
                        ->where('consulting_room', $consultingRoom)
                        ->active()
                        ->where('id', '!=', $locked->id)
                        ->where('starts_at', '<', $endsAt)
                        ->where('ends_at', '>', $startsAt)
                        ->lockForUpdate()
                        ->exists();

                    if ($roomOverlap) {
                        throw ValidationException::withMessages([
                            'consulting_room' => sprintf('El consultorio %s ya está ocupado en ese horario.', $consultingRoom),
                        ]);
                    }
                }
            }

            $previousStartsAt = $locked->starts_at->toIso8601String();
            $previousProfessionalId = $locked->professional_id;
            $previousGoogleEventId = $locked->google_event_id;
            $professionalChanged = $previousProfessionalId !== $professional->id;

            $updatePayload = [
                'professional_id' => $professional->id,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'consulting_room' => $consultingRoom,
            ];

            if ($professionalChanged && $previousGoogleEventId !== null) {
                $updatePayload['google_event_id'] = null;
            }

            $locked->update($updatePayload);

            $this->auditLog->handle(
                action: AuditAction::Update,
                auditable: $locked,
                actor: $actor,
                metadata: [
                    'appointment_code' => $locked->appointment_code,
                    'action_detail' => 'rescheduled',
                    'from_starts_at' => $previousStartsAt,
                    'to_starts_at' => $startsAt->toIso8601String(),
                    'from_professional_id' => $previousProfessionalId,
                    'to_professional_id' => $professional->id,
                ],
                tenantId: $tenant->id,
            );

            SyncAppointmentToGoogleCalendarJob::dispatch(
                $tenant->id,
                $locked->id,
                $professionalChanged ? $previousProfessionalId : null,
                $professionalChanged ? $previousGoogleEventId : null,
            )->afterCommit();

            return $locked;
        });
    }
}
