<?php

declare(strict_types=1);

namespace App\Jobs\Landlord;

use App\Contracts\Landlord\FluviaSaasBillingClientInterface;
use App\Enums\BillingCycle;
use App\Models\LandlordBillingConnection;
use App\Models\LandlordBillingSyncLog;
use App\Models\SaasInvoice;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class EmitSaasInvoiceToFluviaJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(
        public readonly int $saasInvoiceId,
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

        $invoice = SaasInvoice::query()->with(['tenant', 'subscription', 'plan'])->find($this->saasInvoiceId);

        if (! $invoice instanceof SaasInvoice || ! $invoice->tenant instanceof Tenant || ! $invoice->subscription instanceof TenantSubscription) {
            return;
        }

        $tenant = $invoice->tenant;
        $subscription = $invoice->subscription;

        $log = LandlordBillingSyncLog::query()->firstOrCreate(
            ['idempotency_key' => 'emit-'.$invoice->idempotency_key],
            [
                'tenant_id' => $tenant->id,
                'saas_invoice_id' => $invoice->id,
                'direction' => 'outbound',
                'endpoint' => '/api/v1/documentos-venta/sincronizar',
                'status' => 'queued',
                'payload_summary' => [
                    'subdomain' => $tenant->subdomain,
                    'total_cop' => $invoice->total_cop,
                ],
            ],
        );

        try {
            $customerId = $subscription->fluvia_customer_id;

            if ($customerId === null || $customerId === '') {
                $customerResult = $client->upsertCustomer($connection, $tenant, 'saas-cli-'.$tenant->id.'-'.$invoice->id);
                $customerId = $customerResult['fluvia_customer_id'];
                $subscription->update(['fluvia_customer_id' => $customerId]);
            }

            $plan = $invoice->plan;
            $itemCode = $plan !== null
                ? ($subscription->billing_cycle === BillingCycle::Yearly
                    ? ($plan->fluvia_item_code_yearly ?? $plan->fluvia_item_code_monthly)
                    : $plan->fluvia_item_code_monthly)
                : null;

            $result = $client->emitSubscriptionInvoice($connection, $tenant, $invoice, $customerId, $itemCode);

            $invoice->update([
                'fluvia_invoice_id' => $result['fluvia_invoice_id'],
                'invoice_number' => $result['invoice_number'],
                'fluvia_pdf_url' => $result['pdf_url'],
                'sync_status' => 'synced',
                'sync_error' => null,
            ]);

            $log->update([
                'status' => 'synced',
                'http_status' => 200,
                'payload_summary' => [
                    'subdomain' => $tenant->subdomain,
                    'invoice_number' => $result['invoice_number'],
                    'fluvia_invoice_id' => $result['fluvia_invoice_id'],
                ],
                'synced_at' => now()->utc(),
            ]);
        } catch (Throwable $exception) {
            $invoice->update([
                'sync_status' => 'failed',
                'sync_error' => mb_substr($exception->getMessage(), 0, 500),
            ]);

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
