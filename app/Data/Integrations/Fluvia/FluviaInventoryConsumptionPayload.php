<?php

declare(strict_types=1);

namespace App\Data\Integrations\Fluvia;

/**
 * Payload administrativo para descuento de insumos consumidos en Fluvia ERP (POST /api/v1/inventario/consumos).
 * Política Cero PHI (Ley 1581): jamás incluye datos de paciente, diagnósticos ni notas clínicas.
 */
readonly class FluviaInventoryConsumptionPayload
{
    /**
     * @param  array<int, array{sku: string, quantity: float, unit_code?: string|null}>  $items
     */
    public function __construct(
        public string $idempotencyKey,
        public string $externalReference,
        public string $warehouseCode,
        public array $items,
        public string $consumedAtIso,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'external_reference' => $this->externalReference,
            'warehouse_code' => $this->warehouseCode,
            'consumed_at' => $this->consumedAtIso,
            'items' => array_map(
                static fn (array $item): array => [
                    'sku' => $item['sku'],
                    'quantity' => round($item['quantity'], 3),
                    'unit_code' => $item['unit_code'] ?? 'UND',
                ],
                $this->items,
            ),
        ];
    }
}
