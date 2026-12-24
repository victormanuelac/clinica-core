<?php

declare(strict_types=1);

namespace App\Contracts\Landlord;

use App\Models\LandlordBillingConnection;
use App\Models\SaasInvoice;
use App\Models\Tenant;

interface FluviaSaasBillingClientInterface
{
    /**
     * Registra o actualiza la clínica como tercero/cliente en el Fluvia ERP del Operador SaaS.
     *
     * @return array{fluvia_customer_id: string}
     */
    public function upsertCustomer(
        LandlordBillingConnection $connection,
        Tenant $tenant,
        string $idempotencyKey,
    ): array;

    /**
     * Emite/sincroniza una factura de suscripción SaaS en Fluvia ERP.
     *
     * @return array{
     *     fluvia_invoice_id: string,
     *     invoice_number: string,
     *     pdf_url: string|null,
     * }
     */
    public function emitSubscriptionInvoice(
        LandlordBillingConnection $connection,
        Tenant $tenant,
        SaasInvoice $invoice,
        string $fluviaCustomerId,
        ?string $itemCode,
    ): array;

    /**
     * Consulta el estado real de pago de una factura SaaS en Fluvia (reconciliación nocturna / manual).
     *
     * @return array{
     *     status: string,
     *     paid_amount: float,
     *     payment_reference: string|null,
     *     pdf_url: string|null,
     * }
     */
    public function fetchInvoiceStatus(
        LandlordBillingConnection $connection,
        string $fluviaInvoiceId,
    ): array;

    /**
     * Verifica conectividad básica del token Sanctum contra el Fluvia SaaS configurado.
     */
    public function verifyConnection(LandlordBillingConnection $connection): bool;
}
