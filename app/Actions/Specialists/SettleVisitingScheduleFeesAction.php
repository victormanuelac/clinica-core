<?php

declare(strict_types=1);

namespace App\Actions\Specialists;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Enums\VisitFeeBasis;
use App\Enums\VisitScheduleStatus;
use App\Jobs\Integrations\SyncVisitingFeeToFluviaJob;
use App\Models\ErpConnection;
use App\Models\SpecialistVisitSchedule;
use App\Models\SpecialistVisitSettlement;
use App\Models\User;
use App\Services\Specialists\VisitFeeCalculator;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

readonly class SettleVisitingScheduleFeesAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
        private VisitFeeCalculator $calculator,
    ) {}

    /**
     * Liquida los honorarios de una fecha de visita y los causa en CxP de Fluvia.
     *
     * Una jornada recurrente sigue activa: cada visita se liquida por separado.
     */
    public function handle(
        SpecialistVisitSchedule $schedule,
        string $visitDate,
        User $actor,
        ?float $overrideFeeAmount = null,
    ): SpecialistVisitSettlement {
        $tenant = $this->tenantContext->get();

        if ($tenant === null || $schedule->tenant_id !== $tenant->id) {
            throw new RuntimeException('No hay clínica activa válida para liquidar honorarios.');
        }

        if ($overrideFeeAmount !== null && $overrideFeeAmount <= 0.0) {
            throw ValidationException::withMessages(['settlement_amount' => 'El valor manual debe ser mayor que cero.']);
        }

        $timezone = $tenant->timezone !== '' ? $tenant->timezone : (string) config('clinica.display_timezone', 'America/Bogota');

        $settlement = DB::transaction(function () use ($tenant, $schedule, $visitDate, $actor, $overrideFeeAmount, $timezone): SpecialistVisitSettlement {
            $locked = SpecialistVisitSchedule::query()
                ->with(['professional'])
                ->lockForUpdate()
                ->findOrFail($schedule->id);

            if (! in_array($locked->status, [VisitScheduleStatus::Confirmed, VisitScheduleStatus::Completed], true)) {
                throw ValidationException::withMessages([
                    'settlement_date' => 'La jornada debe estar confirmada o completada antes de liquidar honorarios.',
                ]);
            }

            $pendingDates = $this->calculator->pendingDates($locked);

            if (! in_array($visitDate, $pendingDates, true)) {
                throw ValidationException::withMessages([
                    'settlement_date' => 'Esa fecha no es una visita pendiente: aún no ocurre, no pertenece a la jornada o ya se liquidó.',
                ]);
            }

            $fee = $overrideFeeAmount !== null
                ? [
                    'basis' => VisitFeeBasis::Manual,
                    'attended' => $this->calculator->attendedCount($locked, $visitDate),
                    'base' => null,
                    'percentage' => null,
                    'includes_medications' => null,
                    'amount' => $overrideFeeAmount,
                ]
                : $this->calculator->calculate($locked, $visitDate);

            $created = SpecialistVisitSettlement::query()->create([
                'tenant_id' => $tenant->id,
                'specialist_visit_schedule_id' => $locked->id,
                'visit_date' => $visitDate,
                'basis' => $fee['basis'],
                'attended_appointments_count' => $fee['attended'],
                'base_amount' => $fee['base'],
                'fee_percentage' => $fee['percentage'],
                'includes_medications' => $fee['includes_medications'],
                'amount' => number_format($fee['amount'], 2, '.', ''),
                'settled_by_user_id' => $actor->id,
                'settled_at' => now()->utc(),
            ]);

            $lastDate = ($locked->end_date ?? $locked->start_date)->toDateString();
            $isOver = $lastDate <= CarbonImmutable::now($timezone)->toDateString();

            if ($locked->status === VisitScheduleStatus::Confirmed && $isOver && $pendingDates === [$visitDate]) {
                $locked->update(['status' => VisitScheduleStatus::Completed]);
            }

            $this->auditLog->handle(
                action: AuditAction::Create,
                auditable: $created,
                actor: $actor,
                metadata: [
                    'schedule_id' => $locked->id,
                    'visit_date' => $visitDate,
                    'basis' => $fee['basis']->value,
                    'includes_medications' => $fee['includes_medications'],
                    'settlement_amount' => $created->amount,
                    'appointments_count' => $fee['attended'],
                ],
                tenantId: $tenant->id,
            );

            return $created;
        });

        $connection = ErpConnection::query()->first();

        if ($connection instanceof ErpConnection && $connection->canDispatch()) {
            SyncVisitingFeeToFluviaJob::dispatch(
                $tenant->id,
                $schedule->id,
                'cxp-visit-settlement-'.$settlement->id,
                $settlement->id,
            );
        }

        return $settlement->refresh();
    }
}
