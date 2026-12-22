<?php

declare(strict_types=1);

namespace App\Data\Integrations\Fluvia;

/**
 * Payload estrictamente fiscal/administrativo para Fluvia ERP (CERO datos clínicos ni diagnósticos).
 */
readonly class FluviaThirdPartyPayload
{
    public function __construct(
        public string $externalId,
        public string $documentType,
        public string $documentNumber,
        public string $fullName,
        public ?string $email = null,
        public ?string $phone = null,
        public ?string $address = null,
    ) {}

    /**
     * @return array{
     *     external_id: string,
     *     document_type: string,
     *     document_number: string,
     *     full_name: string,
     *     email: string|null,
     *     phone: string|null,
     *     address: string|null,
     * }
     */
    public function toArray(): array
    {
        return [
            'external_id' => $this->externalId,
            'document_type' => $this->documentType,
            'document_number' => $this->documentNumber,
            'full_name' => $this->fullName,
            'email' => $this->email,
            'phone' => $this->phone,
            'address' => $this->address,
        ];
    }
}
