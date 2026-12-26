<?php

declare(strict_types=1);

namespace App\Services\Integrations;

use App\Contracts\Integrations\FluviaClientInterface;
use App\Data\Integrations\Fluvia\FluviaInventoryConsumptionPayload;
use App\Data\Integrations\Fluvia\FluviaInvoiceSyncPayload;
use App\Data\Integrations\Fluvia\FluviaReceiptPayload;
use App\Data\Integrations\Fluvia\FluviaThirdPartyPayload;
use App\Data\Integrations\Fluvia\FluviaVisitingFeePayload;
use App\Models\ErpConnection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class HttpFluviaClient implements FluviaClientInterface
{
    public function upsertThirdParty(
        ErpConnection $connection,
        FluviaThirdPartyPayload $payload,
        string $idempotencyKey,
    ): array {
        $response = $this->request($connection, $idempotencyKey)
            ->post('/api/v1/terceros/upsert', $payload->toArray());

        if (! $response->successful()) {
            throw new RuntimeException(sprintf(
                'Error sincronizando tercero hacia Fluvia ERP (HTTP %d).',
                $response->status(),
            ));
        }

        $externalId = $response->json('fluvia_third_party_id') ?? $response->json('id');

        if (! is_string($externalId) && ! is_int($externalId)) {
            throw new RuntimeException('Fluvia ERP no devolvió identificador de tercero.');
        }

        return ['fluvia_third_party_id' => (string) $externalId];
    }

    public function getActiveCashShift(ErpConnection $connection): ?array
    {
        $response = $this->request($connection)
            ->get('/api/v1/cajas/turno-activo');

        if ($response->status() === 404) {
            return null;
        }

        if (! $response->successful()) {
            throw new RuntimeException(sprintf(
                'Error consultando turno activo de caja en Fluvia ERP (HTTP %d).',
                $response->status(),
            ));
        }

        $shiftId = $response->json('shift_id') ?? $response->json('id');

        if (! is_string($shiftId) && ! is_int($shiftId)) {
            return null;
        }

        return [
            'shift_id' => (string) $shiftId,
            'cash_register_name' => (string) ($response->json('cash_register_name') ?? 'Caja'),
        ];
    }

    public function recordReceipt(
        ErpConnection $connection,
        FluviaReceiptPayload $payload,
    ): array {
        $response = $this->request($connection, $payload->idempotencyKey)
            ->post('/api/v1/recaudos', $payload->toArray());

        if (! $response->successful()) {
            throw new RuntimeException(sprintf(
                'Error registrando recaudo en Fluvia ERP (HTTP %d).',
                $response->status(),
            ));
        }

        $receiptId = $response->json('fluvia_receipt_id') ?? $response->json('id');

        return [
            'fluvia_receipt_id' => is_string($receiptId) || is_int($receiptId) ? (string) $receiptId : $payload->idempotencyKey,
        ];
    }

    public function syncValidatedInvoice(
        ErpConnection $connection,
        FluviaInvoiceSyncPayload $payload,
    ): array {
        $response = $this->request($connection, $payload->idempotencyKey)
            ->post('/api/v1/documentos-venta/sincronizar', $payload->toArray());

        if (! $response->successful()) {
            throw new RuntimeException(sprintf(
                'Error sincronizando documento validado hacia Fluvia ERP (HTTP %d).',
                $response->status(),
            ));
        }

        $docId = $response->json('fluvia_document_id') ?? $response->json('id');

        return [
            'fluvia_document_id' => is_string($docId) || is_int($docId) ? (string) $docId : $payload->invoiceNumber,
        ];
    }

    public function syncVisitingSpecialistFee(
        ErpConnection $connection,
        FluviaVisitingFeePayload $payload,
    ): array {
        $response = $this->request($connection, $payload->idempotencyKey)
            ->post('/api/v1/cuentas-por-pagar/honorarios', $payload->toArray());

        if (! $response->successful()) {
            throw new RuntimeException(sprintf(
                'Error causando honorarios de especialista visitante en Fluvia ERP (HTTP %d).',
                $response->status(),
            ));
        }

        $payableId = $response->json('fluvia_payable_id') ?? $response->json('id');

        return [
            'fluvia_payable_id' => is_string($payableId) || is_int($payableId) ? (string) $payableId : $payload->scheduleReference,
        ];
    }

    public function recordInventoryConsumption(
        ErpConnection $connection,
        FluviaInventoryConsumptionPayload $payload,
    ): array {
        $response = $this->request($connection, $payload->idempotencyKey)
            ->post('/api/v1/inventario/consumos', $payload->toArray());

        if (! $response->successful()) {
            throw new RuntimeException(sprintf(
                'Error registrando consumo de inventario en Fluvia ERP (HTTP %d).',
                $response->status(),
            ));
        }

        $movementId = $response->json('fluvia_movement_id') ?? $response->json('id');

        return [
            'fluvia_movement_id' => is_string($movementId) || is_int($movementId) ? (string) $movementId : $payload->externalReference,
        ];
    }

    private function request(ErpConnection $connection, ?string $idempotencyKey = null): PendingRequest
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
            ->timeout(10)
            // Sin `throw`: un 404 del turno de caja es una respuesta válida, no una falla.
            ->retry(2, 200, $this->isTransient(...), throw: false);
    }

    private function isTransient(Throwable $exception): bool
    {
        return $exception instanceof ConnectionException
            || ($exception instanceof RequestException && ($exception->response->serverError() || $exception->response->status() === 429));
    }
}
