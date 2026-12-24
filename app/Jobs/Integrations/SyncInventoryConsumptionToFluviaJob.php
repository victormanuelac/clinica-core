<?php

declare(strict_types=1);

namespace App\Jobs\Integrations;

use App\Contracts\Integrations\FluviaClientInterface;
use App\Data\Integrations\Fluvia\FluviaInventoryConsumptionPayload;
use App\Enums\ErpSyncDirection;
use App\Enums\ErpSyncStatus;
use App\Models\ErpConnection;
use App\Models\ErpSyncLog;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SyncInventoryConsumptionToFluviaJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /**
     * @param  array<int, array{sku: string, quantity: float, unit_code?: string|null}>  $items
     */
    public function __construct(
        public readonly int $tenantId,
        public readonly string $externalReference,
        public readonly string $warehouseCode,
        public readonly array $items,
        public readonly string $idempotencyKey,
        public readonly ?int $entityId = null,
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

        if (! $tenant instanceof Tenant || $this->items === []) {
            return;
        }

        $tenantContext->runForTenant($tenant, function () use ($fluviaClient, $tenant): void {
            $connection = ErpConnection::query()->first();

            if (! $connection instanceof ErpConnection || ! $connection->canDispatch()) {
                return;
            }

            $log = ErpSyncLog::query()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'idempotency_key' => $this->idempotencyKey,
                ],
                [
                    'direction' => ErpSyncDirection::Outbound,
                    'entity_type' => 'inventory_consumption',
                    'entity_id' => $this->entityId,
                    'endpoint' => '/api/v1/inventario/consumos',
                    'status' => ErpSyncStatus::Queued,
                    'payload_summary' => [
                        'external_reference' => $this->externalReference,
                        'warehouse_code' => $this->warehouseCode,
                        'items_count' => count($this->items),
                        'items' => $this->items,
                    ],
                ],
            );

            try {
                $payload = new FluviaInventoryConsumptionPayload(
                    idempotencyKey: $this->idempotencyKey,
                    externalReference: $this->externalReference,
                    warehouseCode: $this->warehouseCode,
                    items: $this->items,
                    consumedAtIso: now()->setTimezone($tenant->timezone)->toIso8601String(),
                );

                $result = $fluviaClient->recordInventoryConsumption($connection, $payload);

                $log->update([
                    'status' => ErpSyncStatus::Synced,
                    'http_status' => 200,
                    'fluvia_external_id' => $result['fluvia_movement_id'],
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
