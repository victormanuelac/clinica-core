<?php

declare(strict_types=1);

namespace App\Jobs\Landlord;

use App\Contracts\Landlord\FluviaSaasBillingClientInterface;
use App\Models\LandlordBillingConnection;
use App\Models\LandlordBillingSyncLog;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SyncTenantCustomerToFluviaSaasJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(
        public readonly int $tenantId,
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

    public function handle(FluviaSaasBillingClientInterface $client): void
    {
        $connection = LandlordBillingConnection::activeFluvia();

        if (! $connection instanceof LandlordBillingConnection || ! $connection->canDispatch()) {
            return;
        }

        $tenant = Tenant::query()->find($this->tenantId);

        if (! $tenant instanceof Tenant) {
            return;
        }

        $log = LandlordBillingSyncLog::query()->firstOrCreate(
            ['idempotency_key' => $this->idempotencyKey],
            [
                'tenant_id' => $tenant->id,
                'direction' => 'outbound',
                'endpoint' => '/api/v1/terceros/upsert',
                'status' => 'queued',
                'payload_summary' => ['subdomain' => $tenant->subdomain, 'nit' => $tenant->nit],
            ],
        );

        try {
            $result = $client->upsertCustomer($connection, $tenant, $this->idempotencyKey);
            $customerId = $result['fluvia_customer_id'];

            $subscription = $tenant->currentSubscription()->first();

            if ($subscription instanceof TenantSubscription) {
                $subscription->update(['fluvia_customer_id' => $customerId]);
            }

            $log->update([
                'status' => 'synced',
                'http_status' => 200,
                'payload_summary' => [
                    'subdomain' => $tenant->subdomain,
                    'fluvia_customer_id' => $customerId,
                ],
                'synced_at' => now()->utc(),
            ]);
        } catch (Throwable $exception) {
            $log->update([
                'status' => 'failed',
                'payload_summary' => [
                    'subdomain' => $tenant->subdomain,
                    'error' => class_basename($exception),
                ],
            ]);

            throw $exception;
        }
    }
}
