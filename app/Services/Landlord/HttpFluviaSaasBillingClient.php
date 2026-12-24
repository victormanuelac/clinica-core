<?php

declare(strict_types=1);

namespace App\Services\Landlord;

use App\Contracts\Landlord\FluviaSaasBillingClientInterface;
use App\Models\LandlordBillingConnection;
use App\Models\SaasInvoice;
use App\Models\Tenant;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class HttpFluviaSaasBillingClient implements FluviaSaasBillingClientInterface
{
    public function upsertCustomer(
        LandlordBillingConnection $connection,
        Tenant $tenant,
        string $idempotencyKey,
    ): array {
        $response = $this->request($connection, $idempotencyKey)
            ->post('/api/v1/terceros/upsert', [
                'external_id' => 'tenant-'.$tenant->subdomain,
                'document_type' => 'NIT',
                'document_number' => $tenant->nit,
                'full_name' => $tenant->name,
                'email' => $tenant->billing_email ?? $tenant->contact_email,
                'phone' => $tenant->contact_phone,
                'city' => $tenant->city,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException(sprintf(
                'Error registrando clínica en Fluvia SaaS (HTTP %d).',
                $response->status(),
            ));
        }

        $customerId = $response->json('fluvia_third_party_id') ?? $response->json('id');

        if (! is_string($customerId) && ! is_int($customerId)) {
            throw new RuntimeException('Fluvia SaaS no devolvió identificador del cliente/tercero.');
        }

        return ['fluvia_customer_id' => (string) $customerId];
    }

    public function emitSubscriptionInvoice(
        LandlordBillingConnection $connection,
        Tenant $tenant,
        SaasInvoice $invoice,
        string $fluviaCustomerId,
        ?string $itemCode,
    ): array {
        $response = $this->request($connection, $invoice->idempotency_key)
            ->post('/api/v1/documentos-venta/sincronizar', [
                'external_reference' => $invoice->uuid,
                'idempotency_key' => $invoice->idempotency_key,
                'customer_third_party_id' => $fluviaCustomerId,
                'tenant_subdomain' => $tenant->subdomain,
                'item_code' => $itemCode ?? 'SKU-SAAS-CLINICA',
                'period_start' => $invoice->period_start->toDateString(),
                'period_end' => $invoice->period_end->toDateString(),
                'due_date' => $invoice->due_date->toDateString(),
                'currency' => 'COP',
                'subtotal' => (float) $invoice->subtotal_cop,
                'tax' => (float) $invoice->tax_cop,
                'total' => (float) $invoice->total_cop,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException(sprintf(
                'Error emitiendo factura SaaS en Fluvia ERP (HTTP %d).',
                $response->status(),
            ));
        }

        $fluviaId = $response->json('fluvia_document_id') ?? $response->json('fluvia_invoice_id') ?? $response->json('id');
        $number = $response->json('invoice_number') ?? $response->json('number') ?? ('FV-SAAS-'.str_pad((string) $invoice->id, 5, '0', STR_PAD_LEFT));
        $pdfUrl = $response->json('pdf_url');

        return [
            'fluvia_invoice_id' => is_string($fluviaId) || is_int($fluviaId) ? (string) $fluviaId : $invoice->uuid,
            'invoice_number' => (string) $number,
            'pdf_url' => is_string($pdfUrl) && $pdfUrl !== '' ? $pdfUrl : null,
        ];
    }

    public function fetchInvoiceStatus(
        LandlordBillingConnection $connection,
        string $fluviaInvoiceId,
    ): array {
        $response = $this->request($connection)
            ->get('/api/v1/documentos-venta/'.urlencode($fluviaInvoiceId).'/estado');

        if (! $response->successful()) {
            throw new RuntimeException(sprintf(
                'Error consultando estado de factura en Fluvia SaaS (HTTP %d).',
                $response->status(),
            ));
        }

        $pdfUrl = $response->json('pdf_url');
        $ref = $response->json('payment_reference');

        return [
            'status' => strtolower(trim((string) ($response->json('status') ?? 'issued'))),
            'paid_amount' => (float) ($response->json('paid_amount') ?? 0),
            'payment_reference' => is_string($ref) && $ref !== '' ? $ref : null,
            'pdf_url' => is_string($pdfUrl) && $pdfUrl !== '' ? $pdfUrl : null,
        ];
    }

    public function verifyConnection(LandlordBillingConnection $connection): bool
    {
        $response = $this->request($connection)->get('/api/user');

        return $response->successful();
    }

    private function request(LandlordBillingConnection $connection, ?string $idempotencyKey = null): PendingRequest
    {
        $headers = [
            'X-Tenant-Host' => $connection->tenant_host,
        ];

        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        return Http::baseUrl(rtrim($connection->base_url, '/'))
            ->withToken((string) $connection->api_token_encrypted)
            ->withHeaders($headers)
            ->acceptJson()
            ->timeout(12)
            ->retry(2, 200);
    }
}
