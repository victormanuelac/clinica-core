<?php

declare(strict_types=1);

namespace App\Jobs\Integrations;

use App\Contracts\Integrations\FluviaClientInterface;
use App\Data\Integrations\Fluvia\FluviaVisitingFeePayload;
use App\Enums\ErpSyncDirection;
use App\Enums\ErpSyncStatus;
use App\Models\ErpConnection;
use App\Models\ErpSyncLog;
use App\Models\Professional;
use App\Models\SpecialistVisitSchedule;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SyncVisitingFeeToFluviaJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $scheduleId,
        public readonly string $idempotencyKey,
    ) {
        $this->onQueue('integrations');
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(TenantContext $tenantContext, FluviaClientInterface $fluviaClient): void
    {
        $tenant = Tenant::query()->active()->find($this->tenantId);

        if (! $tenant instanceof Tenant) {
            return;
        }

        $tenantContext->runForTenant($tenant, function () use ($fluviaClient, $tenant): void {
            setPermissionsTeamId($tenant->id);

            $connection = ErpConnection::query()->first();

            if (! $connection instanceof ErpConnection || ! $connection->canDispatch()) {
                return;
            }

            $schedule = SpecialistVisitSchedule::query()
                ->with(['professional.user'])
                ->find($this->scheduleId);

            if (
                ! $schedule instanceof SpecialistVisitSchedule
                || $schedule->settlement_amount === null
                || (float) $schedule->settlement_amount <= 0.0
                || $schedule->fluvia_payable_id !== null
            ) {
                return;
            }

            $professional = $schedule->professional;

            if (! $professional instanceof Professional) {
                return;
            }

            $professionalUser = $professional->user;
            $scheduleReference = sprintf('VIS-%d-%s', $schedule->id, $schedule->start_date->format('Ymd'));

            $log = ErpSyncLog::query()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'idempotency_key' => $this->idempotencyKey,
                ],
                [
                    'direction' => ErpSyncDirection::Outbound,
                    'entity_type' => SpecialistVisitSchedule::class,
                    'entity_id' => $schedule->id,
                    'endpoint' => '/api/v1/cuentas-por-pagar/honorarios',
                    'status' => ErpSyncStatus::Queued,
                    'payload_summary' => [
                        'schedule_reference' => $scheduleReference,
                        'fee_amount' => (float) $schedule->settlement_amount,
                    ],
                ],
            );

            try {
                // Cero PHI: únicamente datos del especialista, fecha de jornada y monto a causar.
                $result = $fluviaClient->syncVisitingSpecialistFee(
                    $connection,
                    new FluviaVisitingFeePayload(
                        idempotencyKey: $this->idempotencyKey,
                        scheduleReference: $scheduleReference,
                        professionalDocument: $professional->rethus_number,
                        professionalName: $professionalUser !== null ? $professionalUser->name : 'Especialista Visitante',
                        specialty: $professional->specialty,
                        visitDate: $schedule->start_date->toDateString(),
                        attendedAppointmentsCount: $schedule->occupiedSlotsCount(),
                        feeAmount: (float) $schedule->settlement_amount,
                    ),
                );

                $schedule->update([
                    'fluvia_payable_id' => $result['fluvia_payable_id'],
                ]);

                $log->update([
                    'status' => ErpSyncStatus::Synced,
                    'http_status' => 200,
                    'fluvia_external_id' => $result['fluvia_payable_id'],
                    'error_code' => null,
                    'synced_at' => now()->utc(),
                ]);
            } catch (Throwable $exception) {
                $log->update([
                    'status' => ErpSyncStatus::Failed,
                    'error_code' => class_basename($exception),
                ]);

                throw $exception;
            }
        });
    }
}
