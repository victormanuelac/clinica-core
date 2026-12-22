<?php

declare(strict_types=1);

namespace App\Actions\Appointments;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AppointmentStatus;
use App\Enums\AuditAction;
use App\Jobs\Appointments\SyncAppointmentToGoogleCalendarJob;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Professional;
use App\Models\SpecialistVisitSchedule;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

readonly class BookAppointmentAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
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
            $professional = Professional::query()->active()->lockForUpdate()->findOrFail($data['professional_id']);

            $visitScheduleId = $data['visit_schedule_id'] ?? null;
            $consultingRoom = ($data['consulting_room'] ?? '') !== '' ? trim((string) $data['consulting_room']) : null;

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

                $occupied = Appointment::query()
                    ->where('visit_schedule_id', $schedule->id)
                    ->active()
                    ->lockForUpdate()
                    ->count();

                if ($occupied >= $schedule->max_slots) {
                    throw ValidationException::withMessages([
                        'visit_schedule_id' => 'No quedan cupos disponibles en esta jornada de especialista visitante.',
                    ]);
                }

                $consultingRoom ??= $schedule->consulting_room;
            }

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
