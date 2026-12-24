<?php

declare(strict_types=1);

namespace App\Services\Landlord;

use App\Contracts\Landlord\FluviaSaasBillingClientInterface;
use App\Models\LandlordBillingConnection;
use App\Models\SaasInvoice;
use App\Models\Tenant;

class NullFluviaSaasBillingClient implements FluviaSaasBillingClientInterface
{
    public function upsertCustomer(
        LandlordBillingConnection $connection,
        Tenant $tenant,
        string $idempotencyKey,
    ): array {
        return [
            'fluvia_customer_id' => 'flv-saas-cli-'.str_pad((string) $tenant->id, 4, '0', STR_PAD_LEFT),
        ];
    }

    public function emitSubscriptionInvoice(
        LandlordBillingConnection $connection,
        Tenant $tenant,
        SaasInvoice $invoice,
        string $fluviaCustomerId,
        ?string $itemCode,
    ): array {
        return [
            'fluvia_invoice_id' => 'flv-saas-inv-'.str_pad((string) $invoice->id, 5, '0', STR_PAD_LEFT),
            'invoice_number' => 'FV-SAAS-'.str_pad((string) $invoice->id, 5, '0', STR_PAD_LEFT),
            'pdf_url' => null,
        ];
    }

    public function fetchInvoiceStatus(
        LandlordBillingConnection $connection,
        string $fluviaInvoiceId,
    ): array {
        return [
            'status' => 'issued',
            'paid_amount' => 0.0,
            'payment_reference' => null,
            'pdf_url' => null,
        ];
    }

    public function verifyConnection(LandlordBillingConnection $connection): bool
    {
        return $connection->canDispatch();
    }
}
