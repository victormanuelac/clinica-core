<?php

declare(strict_types=1);

namespace App\Data\Integrations\Fluvia;

/**
 * Payload de causación de honorarios de especialista visitante hacia CxP en Fluvia ERP (CERO PHI).
 */
readonly class FluviaVisitingFeePayload
{
    public function __construct(
        public string $idempotencyKey,
        public string $scheduleReference,
        public string $professionalDocumentType,
        public string $professionalDocument,
        public string $professionalName,
        public string $specialty,
        public string $visitDate,
        public int $attendedAppointmentsCount,
        public float $feeAmount,
    ) {}

    /**
     * @return array{
     *     schedule_reference: string,
     *     professional_document_type: string,
     *     professional_document: string,
     *     professional_name: string,
     *     specialty: string,
     *     visit_date: string,
     *     attended_appointments_count: int,
     *     fee_amount: float,
     *     currency: string,
     * }
     */
    public function toArray(): array
    {
        return [
            'schedule_reference' => $this->scheduleReference,
            'professional_document_type' => $this->professionalDocumentType,
            'professional_document' => $this->professionalDocument,
            'professional_name' => $this->professionalName,
            'specialty' => $this->specialty,
            'visit_date' => $this->visitDate,
            'attended_appointments_count' => $this->attendedAppointmentsCount,
            'fee_amount' => round($this->feeAmount, 2),
            'currency' => 'COP',
        ];
    }
}
