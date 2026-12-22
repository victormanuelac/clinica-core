<?php

declare(strict_types=1);

namespace App\Actions\Specialists;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Enums\VisitScheduleStatus;
use App\Models\SpecialistVisitSchedule;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

readonly class TransitionVisitScheduleStatusAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
    ) {}

    public function handle(
        SpecialistVisitSchedule $schedule,
        VisitScheduleStatus $targetStatus,
        User $actor,
    ): SpecialistVisitSchedule {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null || $schedule->tenant_id !== $tenantId) {
            throw new RuntimeException('No hay clínica activa válida para actualizar la jornada.');
        }

        if (! $this->isValidTransition($schedule->status, $targetStatus)) {
            throw ValidationException::withMessages([
                'status' => sprintf(
                    'No es posible pasar la jornada de estado "%s" a "%s".',
                    $schedule->status->label(),
                    $targetStatus->label(),
                ),
            ]);
        }

        return DB::transaction(function () use ($schedule, $targetStatus, $actor, $tenantId): SpecialistVisitSchedule {
            $locked = SpecialistVisitSchedule::query()->lockForUpdate()->findOrFail($schedule->id);
            $previous = $locked->status->value;

            $locked->update(['status' => $targetStatus]);

            $this->auditLog->handle(
                action: AuditAction::Update,
                auditable: $locked,
                actor: $actor,
                metadata: [
                    'from_status' => $previous,
                    'to_status' => $targetStatus->value,
                ],
                tenantId: $tenantId,
            );

            return $locked;
        });
    }

    private function isValidTransition(VisitScheduleStatus $from, VisitScheduleStatus $to): bool
    {
        return match ($from) {
            VisitScheduleStatus::Draft => in_array($to, [VisitScheduleStatus::Published, VisitScheduleStatus::Cancelled], true),
            VisitScheduleStatus::Published => in_array($to, [VisitScheduleStatus::Confirmed, VisitScheduleStatus::Cancelled], true),
            VisitScheduleStatus::Confirmed => in_array($to, [VisitScheduleStatus::Completed, VisitScheduleStatus::Cancelled], true),
            VisitScheduleStatus::Completed, VisitScheduleStatus::Cancelled => false,
        };
    }
}
