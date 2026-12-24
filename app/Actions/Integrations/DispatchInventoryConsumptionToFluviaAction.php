<?php

declare(strict_types=1);

namespace App\Actions\Integrations;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Jobs\Integrations\SyncInventoryConsumptionToFluviaJob;
use App\Models\ErpConnection;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\ValidationException;
use RuntimeException;

readonly class DispatchInventoryConsumptionToFluviaAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
    ) {}

    /**
     * @param  array<int, array{sku: string, quantity: float, unit_code?: string|null}>  $items
     */
    public function handle(
        string $externalReference,
        string $warehouseCode,
        array $items,
        User $actor,
        ?int $entityId = null,
    ): string {
        $tenant = $this->tenantContext->get();

        if ($tenant === null) {
            throw new RuntimeException('No hay clínica activa válida para sincronizar consumos con Fluvia ERP.');
        }

        $connection = ErpConnection::query()->first();

        if (! $connection instanceof ErpConnection || ! $connection->canDispatch()) {
            throw ValidationException::withMessages([
                'erp' => 'La conexión con Fluvia ERP no está configurada o se encuentra inactiva.',
            ]);
        }

        $cleanRef = trim($externalReference);
        $cleanWarehouse = trim($warehouseCode);

        if ($cleanRef === '' || $cleanWarehouse === '' || $items === []) {
            throw ValidationException::withMessages([
                'items' => 'Referencia externa, código de bodega e ítems de consumo son obligatorios.',
            ]);
        }

        $idempotencyKey = 'inv-cons-'.$tenant->id.'-'.substr(sha1($cleanRef.'|'.$cleanWarehouse), 0, 20);

        SyncInventoryConsumptionToFluviaJob::dispatch(
            tenantId: $tenant->id,
            externalReference: $cleanRef,
            warehouseCode: $cleanWarehouse,
            items: $items,
            idempotencyKey: $idempotencyKey,
            entityId: $entityId,
        );

        $this->auditLog->handle(
            action: AuditAction::Create,
            auditable: $connection,
            actor: $actor,
            metadata: [
                'action_detail' => 'fluvia_inventory_consumption_queued',
                'external_reference' => $cleanRef,
                'warehouse_code' => $cleanWarehouse,
                'items_count' => count($items),
                'idempotency_key' => $idempotencyKey,
            ],
            tenantId: $tenant->id,
        );

        return $idempotencyKey;
    }
}
