<?php

declare(strict_types=1);

namespace App\Actions\Appointments;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AppointmentStatus;
use App\Enums\AuditAction;
use App\Enums\ClinicPermission;
use App\Jobs\Appointments\SyncAppointmentToGoogleCalendarJob;
use App\Models\Appointment;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

readonly class UpdateAppointmentStatusAction
{
    private const CLINICAL_STATUSES = [
        AppointmentStatus::Arrived,
        AppointmentStatus::InProgress,
        AppointmentStatus::Completed,
        AppointmentStatus::NoShow,
    ];

    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
    ) {}

    public function handle(Appointment $appointment, AppointmentStatus $status, User $actor): Appointment
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null || $appointment->tenant_id !== $tenantId) {
            throw new RuntimeException('No hay clínica activa válida para actualizar la cita.');
        }

        return DB::transaction(function () use ($appointment, $status, $actor, $tenantId): Appointment {
            $locked = Appointment::query()
                ->with('professional')
                ->lockForUpdate()
                ->findOrFail($appointment->id);

            $canManageAgenda = $actor->can(ClinicPermission::AppointmentsManage->value);

            if (! $canManageAgenda) {
                $ownsAppointment = $actor->can(ClinicPermission::ClinicalRecordsWrite->value)
                    && $locked->professional?->user_id === $actor->id;

                if (! $ownsAppointment || ! in_array($status, self::CLINICAL_STATUSES, true)) {
                    throw new AuthorizationException('No tienes permisos para asignar este estado a la cita.');
                }
            }

            if ($locked->status === AppointmentStatus::Completed && $status !== AppointmentStatus::Completed) {
                throw ValidationException::withMessages([
                    'status' => 'Una cita ya atendida no puede cambiar de estado.',
                ]);
            }

            if ($locked->status === AppointmentStatus::Cancelled && $status === AppointmentStatus::Completed) {
                throw ValidationException::withMessages([
                    'status' => 'Una cita cancelada no puede marcarse como atendida directamente.',
                ]);
            }

            $previousStatus = $locked->status->value;
            $locked->update(['status' => $status]);

            $this->auditLog->handle(
                action: AuditAction::Update,
                auditable: $locked,
                actor: $actor,
                metadata: [
                    'appointment_code' => $locked->appointment_code,
                    'from_status' => $previousStatus,
                    'to_status' => $status->value,
                ],
                tenantId: $tenantId,
            );

            if ($status === AppointmentStatus::Cancelled) {
                SyncAppointmentToGoogleCalendarJob::dispatch($tenantId, $locked->id)->afterCommit();
            }

            return $locked;
        });
    }
}
