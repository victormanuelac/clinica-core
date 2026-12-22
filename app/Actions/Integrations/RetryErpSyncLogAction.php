<?php

declare(strict_types=1);

namespace App\Actions\Integrations;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Enums\ErpSyncStatus;
use App\Jobs\Integrations\SyncPatientToFluviaJob;
use App\Jobs\Integrations\SyncReceiptToFluviaJob;
use App\Jobs\Integrations\SyncValidatedInvoiceToFluviaJob;
use App\Jobs\Integrations\SyncVisitingFeeToFluviaJob;
use App\Models\ErpSyncLog;
use App\Models\RipsTransmission;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use RuntimeException;

readonly class RetryErpSyncLogAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
    ) {}

    public function handle(ErpSyncLog $log, User $actor): void
    {
        $tenant = $this->tenantContext->get();

        if ($tenant === null || $log->tenant_id !== $tenant->id) {
            throw new RuntimeException('No hay clínica activa válida para reintentar sincronización Fluvia.');
        }

        if ($log->entity_id === null) {
            throw new RuntimeException('El registro de sincronización no posee entidad origen reintentable.');
        }

        $log->update([
            'status' => ErpSyncStatus::Queued,
            'error_code' => null,
        ]);

        match ($log->endpoint) {
            '/api/v1/terceros/upsert' => SyncPatientToFluviaJob::dispatch(
                $tenant->id,
                $log->entity_id,
                $log->idempotency_key,
            ),
            '/api/v1/recaudos' => SyncReceiptToFluviaJob::dispatch(
                $tenant->id,
                $log->entity_id,
                is_string($log->payload_summary['payment_method'] ?? null)
                    ? $log->payload_summary['payment_method']
                    : 'efectivo',
                $log->idempotency_key,
            ),
            '/api/v1/documentos-venta/sincronizar' => SyncValidatedInvoiceToFluviaJob::dispatch(
                $tenant->id,
                RipsTransmission::query()
                    ->where('health_invoice_id', $log->entity_id)
                    ->whereNotNull('cuv_code')
                    ->latest('id')
                    ->firstOrFail()
                    ->id,
                $log->idempotency_key,
            ),
            '/api/v1/cuentas-por-pagar/honorarios' => SyncVisitingFeeToFluviaJob::dispatch(
                $tenant->id,
                $log->entity_id,
                $log->idempotency_key,
            ),
            default => throw new RuntimeException('Endpoint de sincronización no soportado para reintento.'),
        };

        $this->auditLog->handle(
            action: AuditAction::Update,
            auditable: $log,
            actor: $actor,
            metadata: [
                'endpoint' => $log->endpoint,
                'idempotency_key' => $log->idempotency_key,
            ],
            tenantId: $tenant->id,
        );
    }
}
