<?php

declare(strict_types=1);

namespace App\Actions\Integrations;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Enums\ErpSyncStatus;
use App\Jobs\Integrations\SyncInventoryConsumptionToFluviaJob;
use App\Jobs\Integrations\SyncPatientToFluviaJob;
use App\Jobs\Integrations\SyncReceiptToFluviaJob;
use App\Jobs\Integrations\SyncValidatedInvoiceToFluviaJob;
use App\Jobs\Integrations\SyncVisitingFeeToFluviaJob;
use App\Models\ErpSyncLog;
use App\Models\RipsTransmission;
use App\Models\SpecialistVisitSettlement;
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

        if ($log->entity_id === null && $log->endpoint !== '/api/v1/inventario/consumos') {
            throw new RuntimeException('El registro de sincronización no posee entidad origen reintentable.');
        }

        $log->update([
            'status' => ErpSyncStatus::Queued,
            'error_code' => null,
        ]);

        match ($log->endpoint) {
            '/api/v1/terceros/upsert' => SyncPatientToFluviaJob::dispatch(
                $tenant->id,
                (int) $log->entity_id,
                $log->idempotency_key,
            ),
            '/api/v1/recaudos' => SyncReceiptToFluviaJob::dispatch(
                $tenant->id,
                (int) $log->entity_id,
                is_string($log->payload_summary['payment_method'] ?? null)
                    ? $log->payload_summary['payment_method']
                    : 'efectivo',
                $log->idempotency_key,
            ),
            '/api/v1/documentos-venta/sincronizar' => SyncValidatedInvoiceToFluviaJob::dispatch(
                $tenant->id,
                RipsTransmission::query()
                    ->where('health_invoice_id', (int) $log->entity_id)
                    ->whereNotNull('cuv_code')
                    ->latest('id')
                    ->firstOrFail()
                    ->id,
                $log->idempotency_key,
            ),
            '/api/v1/cuentas-por-pagar/honorarios' => $this->dispatchVisitingFeeRetry($tenant->id, $log),
            '/api/v1/inventario/consumos' => $this->dispatchInventoryRetry($tenant->id, $log),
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

    private function dispatchVisitingFeeRetry(int $tenantId, ErpSyncLog $log): void
    {
        $settlement = $log->entity_type === SpecialistVisitSettlement::class
            ? SpecialistVisitSettlement::query()->findOrFail((int) $log->entity_id)
            : null;

        SyncVisitingFeeToFluviaJob::dispatch(
            $tenantId,
            $settlement !== null ? $settlement->specialist_visit_schedule_id : (int) $log->entity_id,
            $log->idempotency_key,
            $settlement?->id,
        );
    }

    private function dispatchInventoryRetry(int $tenantId, ErpSyncLog $log): void
    {
        $summary = is_array($log->payload_summary) ? $log->payload_summary : [];
        $externalRef = is_string($summary['external_reference'] ?? null) ? $summary['external_reference'] : '';
        $warehouseCode = is_string($summary['warehouse_code'] ?? null) ? $summary['warehouse_code'] : '';
        $rawItems = is_array($summary['items'] ?? null) ? $summary['items'] : [];

        if ($externalRef === '' || $warehouseCode === '' || $rawItems === []) {
            throw new RuntimeException('El log de consumo de inventario no contiene ítems suficientes para reintentar.');
        }

        /** @var array<int, array{sku: string, quantity: float, unit_code?: string|null}> $items */
        $items = array_values(array_map(
            static fn (array $item): array => [
                'sku' => (string) ($item['sku'] ?? ''),
                'quantity' => (float) ($item['quantity'] ?? 0),
                'unit_code' => isset($item['unit_code']) ? (string) $item['unit_code'] : null,
            ],
            array_filter($rawItems, static fn (mixed $item): bool => is_array($item)),
        ));

        SyncInventoryConsumptionToFluviaJob::dispatch(
            tenantId: $tenantId,
            externalReference: $externalRef,
            warehouseCode: $warehouseCode,
            items: $items,
            idempotencyKey: $log->idempotency_key,
            entityId: $log->entity_id,
        );
    }
}
