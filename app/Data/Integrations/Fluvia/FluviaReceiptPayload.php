<?php

declare(strict_types=1);

namespace App\Data\Integrations\Fluvia;

/**
 * Payload de recaudo administrativo para Fluvia ERP (CERO datos clínicos).
 */
readonly class FluviaReceiptPayload
{
    public function __construct(
        public string $idempotencyKey,
        public string $externalReference,
        public string $patientThirdPartyId,
        public float $amount,
        public string $paymentMethod,
        public string $shiftId,
        public string $collectedAtIso,
    ) {}

    /**
     * @return array{
     *     external_reference: string,
     *     patient_third_party_id: string,
     *     amount: float,
     *     payment_method: string,
     *     shift_id: string,
     *     collected_at: string,
     *     currency: string,
     * }
     */
    public function toArray(): array
    {
        return [
            'external_reference' => $this->externalReference,
            'patient_third_party_id' => $this->patientThirdPartyId,
            'amount' => round($this->amount, 2),
            'payment_method' => $this->paymentMethod,
            'shift_id' => $this->shiftId,
            'collected_at' => $this->collectedAtIso,
            'currency' => 'COP',
        ];
    }
}
