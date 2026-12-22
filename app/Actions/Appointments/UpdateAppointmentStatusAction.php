<?php

declare(strict_types=1);

namespace App\Actions\Appointments;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AppointmentStatus;
use App\Enums\AuditAction;
use App\Jobs\Appointments\SyncAppointmentToGoogleCalendarJob;
use App\Models\Appointment;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use RuntimeException;

readonly class UpdateAppointmentStatusAction
{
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
            $locked = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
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
