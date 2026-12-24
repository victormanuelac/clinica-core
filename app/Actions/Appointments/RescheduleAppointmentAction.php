<?php

declare(strict_types=1);

namespace App\Actions\Appointments;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AppointmentStatus;
use App\Enums\AuditAction;
use App\Jobs\Appointments\SyncAppointmentToGoogleCalendarJob;
use App\Models\Appointment;
use App\Models\ClinicScheduleSetting;
use App\Models\Professional;
use App\Models\SpecialistVisitSchedule;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

readonly class RescheduleAppointmentAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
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

        $startsAt = CarbonImmutable::parse($data['starts_at'], $tenant->timezone)->utc();
        $endsAt = CarbonImmutable::parse($data['ends_at'], $tenant->timezone)->utc();

        if ($endsAt->lessThanOrEqualTo($startsAt)) {
            throw ValidationException::withMessages([
                'ends_at' => 'La hora de finalización debe ser posterior a la hora de inicio.',
            ]);
        }

        return DB::transaction(function () use ($appointment, $data, $actor, $tenant, $startsAt, $endsAt): Appointment {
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

                    $localDateStr = $startsAt->setTimezone($tenant->timezone)->toDateString();
                    $startDateStr = $schedule->start_date->toDateString();
                    $endDateStr = ($schedule->end_date ?? $schedule->start_date)->toDateString();

                    if ($localDateStr < $startDateStr || $localDateStr > $endDateStr) {
                        throw ValidationException::withMessages([
                            'starts_at' => 'La nueva fecha queda por fuera del rango autorizado para la jornada del especialista visitante.',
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
