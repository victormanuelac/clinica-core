<?php

declare(strict_types=1);

namespace App\Data\Integrations\Fluvia;

/**
 * Payload de factura validada (CUFE/CUV) hacia cartera en Fluvia ERP (CERO datos clínicos).
 */
readonly class FluviaInvoiceSyncPayload
{
    public function __construct(
        public string $idempotencyKey,
        public string $externalReference,
        public string $invoiceNumber,
        public string $issueDate,
        public string $dueDate,
        public string $payerThirdPartyId,
        public string $patientThirdPartyId,
        public float $subtotal,
        public float $copayCollected,
        public float $receivableTotal,
        public ?string $cufe,
        public ?string $cuv,
        public ?string $cucon,
    ) {}

    /**
     * @return array{
     *     external_reference: string,
     *     invoice_number: string,
     *     issue_date: string,
     *     due_date: string,
     *     payer_third_party_id: string,
     *     patient_third_party_id: string,
     *     currency: string,
     *     subtotal: float,
     *     copay_collected: float,
     *     receivable_total: float,
     *     tax_excluded: bool,
     *     metadata: array{cufe: string|null, cuv: string|null, cucon: string|null},
     * }
     */
    public function toArray(): array
    {
        return [
            'external_reference' => $this->externalReference,
            'invoice_number' => $this->invoiceNumber,
            'issue_date' => $this->issueDate,
            'due_date' => $this->dueDate,
            'payer_third_party_id' => $this->payerThirdPartyId,
            'patient_third_party_id' => $this->patientThirdPartyId,
            'currency' => 'COP',
            'subtotal' => round($this->subtotal, 2),
            'copay_collected' => round($this->copayCollected, 2),
            'receivable_total' => round($this->receivableTotal, 2),
            'tax_excluded' => true,
            'metadata' => [
                'cufe' => $this->cufe,
                'cuv' => $this->cuv,
                'cucon' => $this->cucon,
            ],
        ];
    }
}
