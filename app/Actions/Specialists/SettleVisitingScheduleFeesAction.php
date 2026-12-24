<?php

declare(strict_types=1);

namespace App\Actions\Specialists;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AppointmentStatus;
use App\Enums\AuditAction;
use App\Enums\VisitScheduleStatus;
use App\Jobs\Integrations\SyncVisitingFeeToFluviaJob;
use App\Models\ErpConnection;
use App\Models\HealthInvoice;
use App\Models\Professional;
use App\Models\SpecialistVisitSchedule;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use RuntimeException;

readonly class SettleVisitingScheduleFeesAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
    ) {}

    /**
     * Liquida los honorarios de una jornada de especialista visitante y los causa en CxP de Fluvia.
     */
    public function handle(
        SpecialistVisitSchedule $schedule,
        User $actor,
        ?float $overrideFeeAmount = null,
    ): SpecialistVisitSchedule {
        $tenant = $this->tenantContext->get();

        if ($tenant === null || $schedule->tenant_id !== $tenant->id) {
            throw new RuntimeException('No hay clínica activa válida para liquidar honorarios.');
        }

        $settled = DB::transaction(function () use ($tenant, $schedule, $actor, $overrideFeeAmount): SpecialistVisitSchedule {
            $locked = SpecialistVisitSchedule::query()
                ->with(['professional', 'appointments'])
                ->lockForUpdate()
                ->findOrFail($schedule->id);

            if ($locked->settled_at !== null && $locked->settlement_amount !== null) {
                return $locked;
            }

            if (! in_array($locked->status, [VisitScheduleStatus::Confirmed, VisitScheduleStatus::Completed], true)) {
                throw new RuntimeException('La jornada debe estar confirmada o completada antes de liquidar honorarios.');
            }

            $professional = $locked->professional;

            if (! $professional instanceof Professional) {
                throw new RuntimeException('No se encontró el profesional asociado a la jornada.');
            }

            $billableAppointments = $locked->appointments
                ->filter(static fn ($appt): bool => ! in_array($appt->status, [
                    AppointmentStatus::Cancelled,
                    AppointmentStatus::NoShow,
                ], true));

            $feeAmount = $overrideFeeAmount;

            if ($feeAmount === null) {
                if ($professional->fixed_visit_fee !== null && (float) $professional->fixed_visit_fee > 0.0) {
                    $feeAmount = (float) $professional->fixed_visit_fee;
                } else {
                    $percentage = $professional->fee_percentage !== null ? (float) $professional->fee_percentage : 60.0;
                    $appointmentIds = $billableAppointments->pluck('id')->all();

                    $billedTotal = 0.0;
                    if ($appointmentIds !== []) {
                        $billedTotal = (float) HealthInvoice::query()
                            ->whereHas('encounter', static fn ($q) => $q->whereIn('appointment_id', $appointmentIds))
                            ->sum('subtotal_amount');
                    }

                    if ($billedTotal <= 0.0 && $billableAppointments->isEmpty()) {
                        throw new RuntimeException('No existen citas atendidas ni facturadas para liquidar honorarios por porcentaje en esta jornada.');
                    }

                    $baseRevenue = $billedTotal > 0.0
                        ? $billedTotal
                        : $billableAppointments->count() * 85000.0;

                    $feeAmount = round($baseRevenue * ($percentage / 100.0), 2);
                }
            }

            $locked->update([
                'status' => VisitScheduleStatus::Completed,
                'settlement_amount' => number_format(max(0.0, $feeAmount), 2, '.', ''),
                'settled_at' => now()->utc(),
            ]);

            $this->auditLog->handle(
                action: AuditAction::Update,
                auditable: $locked,
                actor: $actor,
                metadata: [
                    'schedule_id' => $locked->id,
                    'settlement_amount' => $locked->settlement_amount,
                    'appointments_count' => $billableAppointments->count(),
                ],
                tenantId: $tenant->id,
            );

            return $locked->refresh();
        });

        $connection = ErpConnection::query()->first();

        if (
            $connection instanceof ErpConnection
            && $connection->canDispatch()
            && $settled->fluvia_payable_id === null
            && (float) ($settled->settlement_amount ?? 0) > 0.0
        ) {
            SyncVisitingFeeToFluviaJob::dispatch(
                $tenant->id,
                $settled->id,
                'cxp-visit-'.$settled->id,
            );
        }

        return $settled->refresh();
    }
}
