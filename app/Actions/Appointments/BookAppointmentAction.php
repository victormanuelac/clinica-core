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
use App\Models\Patient;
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

readonly class BookAppointmentAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
        private AgendaCalendarDataService $calendarData,
        private GoogleCalendarClientInterface $googleCalendar,
    ) {}

    /**
     * @param  array{
     *     patient_id: int,
     *     professional_id: int,
     *     visit_schedule_id?: int|null,
     *     starts_at: string,
     *     ends_at: string,
     *     copay_amount?: string|int|float|null,
     *     consulting_room?: string|null,
     * }  $data
     */
    public function handle(array $data, User $actor): Appointment
    {
        $tenant = $this->tenantContext->get();

        if ($tenant === null) {
            throw new RuntimeException('No hay clínica activa en contexto para agendar la cita.');
        }

        $startsAt = CarbonImmutable::parse($data['starts_at'], $tenant->timezone)->utc();
        $endsAt = CarbonImmutable::parse($data['ends_at'], $tenant->timezone)->utc();

        if ($endsAt->lessThanOrEqualTo($startsAt)) {
            throw ValidationException::withMessages([
                'ends_at' => 'La hora de finalización debe ser posterior a la hora de inicio.',
            ]);
        }

        return DB::transaction(function () use ($data, $actor, $tenant, $startsAt, $endsAt): Appointment {
            $patient = Patient::query()->findOrFail($data['patient_id']);
            $professional = Professional::query()->with('calendarSync')->active()->lockForUpdate()->findOrFail($data['professional_id']);

            $visitScheduleId = $data['visit_schedule_id'] ?? null;
            $consultingRoom = ($data['consulting_room'] ?? '') !== '' ? trim((string) $data['consulting_room']) : null;
            $localStart = $startsAt->setTimezone($tenant->timezone);
            $localEnd = $endsAt->setTimezone($tenant->timezone);

            if ($visitScheduleId !== null) {
                $schedule = SpecialistVisitSchedule::query()
                    ->where('professional_id', $professional->id)
                    ->lockForUpdate()
                    ->findOrFail($visitScheduleId);

                if (! $schedule->status->acceptsBookings()) {
                    throw ValidationException::withMessages([
                        'visit_schedule_id' => 'La jornada del especialista visitante no está habilitada para agendamiento.',
                    ]);
                }

                $localDate = $localStart->startOfDay();
                $localDateStr = $localDate->toDateString();
                $startDateStr = $schedule->start_date->toDateString();
                $endDateStr = ($schedule->end_date ?? $schedule->start_date)->toDateString();

                if ($localDateStr < $startDateStr || $localDateStr > $endDateStr) {
                    throw ValidationException::withMessages([
                        'starts_at' => 'La fecha seleccionada queda fuera del rango autorizado para la jornada del especialista visitante.',
                    ]);
                }

                if (! $this->calendarData->scheduleAppliesToDate($schedule, $localDate)) {
                    throw ValidationException::withMessages([
                        'starts_at' => 'La fecha seleccionada no corresponde a la recurrencia de la jornada del especialista visitante.',
                    ]);
                }

                $scheduleStartHm = substr((string) $schedule->start_time, 0, 5);
                $scheduleEndHm = substr((string) $schedule->end_time, 0, 5);

                if ($localStart->format('H:i') < $scheduleStartHm || $localEnd->format('H:i') > $scheduleEndHm) {
                    throw ValidationException::withMessages([
                        'starts_at' => 'El horario seleccionado queda fuera de la franja autorizada para la jornada del especialista visitante.',
                    ]);
                }

                $occupied = Appointment::query()
                    ->where('visit_schedule_id', $schedule->id)
                    ->active()
                    ->whereBetween('starts_at', [
                        $localDate->startOfDay()->utc(),
                        $localDate->endOfDay()->utc(),
                    ])
                    ->lockForUpdate()
                    ->count();

                if ($occupied >= $schedule->max_slots) {
                    throw ValidationException::withMessages([
                        'visit_schedule_id' => 'No quedan cupos disponibles en esta jornada de especialista visitante.',
                    ]);
                }

                $consultingRoom ??= $schedule->consulting_room;
            }

            $settings = ClinicScheduleSetting::resolveForCurrentTenant($tenant->id);

            if (! $settings->allow_double_booking) {
                $hasOverlap = Appointment::query()
                    ->where('professional_id', $professional->id)
                    ->active()
                    ->where('starts_at', '<', $endsAt)
                    ->where('ends_at', '>', $startsAt)
                    ->lockForUpdate()
                    ->exists();

                if ($hasOverlap) {
                    throw ValidationException::withMessages([
                        'starts_at' => 'El profesional ya tiene una cita programada que se cruza con ese horario.',
                    ]);
                }

                if ($consultingRoom !== null) {
                    $roomOverlap = Appointment::query()
                        ->where('consulting_room', $consultingRoom)
                        ->active()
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

            $calendarSync = $professional->calendarSync;

            if ($calendarSync instanceof CalendarSync && $calendarSync->canSync()) {
                try {
                    $busyIntervals = $this->googleCalendar->fetchBusyIntervals(
                        $calendarSync,
                        $startsAt->toIso8601String(),
                        $endsAt->toIso8601String(),
                    );

                    foreach ($busyIntervals as $interval) {
                        $busyStart = CarbonImmutable::parse($interval['start'])->utc();
                        $busyEnd = CarbonImmutable::parse($interval['end'])->utc();

                        if ($busyStart->lt($endsAt) && $busyEnd->gt($startsAt)) {
                            throw ValidationException::withMessages([
                                'starts_at' => 'El profesional tiene un bloqueo ocupado en Google Calendar en ese horario.',
                            ]);
                        }
                    }
                } catch (ValidationException $validationException) {
                    throw $validationException;
                } catch (Throwable) {
                    // Degradación controlada: si Google Calendar falla, no se bloquea la agenda clínica.
                }
            }

            $code = $this->nextAppointmentCode($tenant->id, $startsAt);

            $appointment = Appointment::query()->create([
                'tenant_id' => $tenant->id,
                'appointment_code' => $code,
                'patient_id' => $patient->id,
                'professional_id' => $professional->id,
                'visit_schedule_id' => $visitScheduleId,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'status' => AppointmentStatus::Scheduled,
                'copay_amount' => number_format((float) ($data['copay_amount'] ?? 0), 2, '.', ''),
                'consulting_room' => $consultingRoom,
            ]);

            $this->auditLog->handle(
                action: AuditAction::Create,
                auditable: $appointment,
                actor: $actor,
                metadata: [
                    'appointment_code' => $appointment->appointment_code,
                    'professional_id' => $professional->id,
                ],
                tenantId: $tenant->id,
            );

            SyncAppointmentToGoogleCalendarJob::dispatch($tenant->id, $appointment->id)->afterCommit();

            return $appointment;
        });
    }

    private function nextAppointmentCode(int $tenantId, CarbonImmutable $startsAt): string
    {
        $year = $startsAt->year;
        $prefix = sprintf('CIT-%d-', $year);

        $latestCode = Appointment::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('appointment_code', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('id')
            ->value('appointment_code');

        $nextSequence = 1;

        if (is_string($latestCode) && preg_match('/(\d+)$/', $latestCode, $matches) === 1) {
            $nextSequence = ((int) $matches[1]) + 1;
        }

        return sprintf('%s%04d', $prefix, $nextSequence);
    }
}
