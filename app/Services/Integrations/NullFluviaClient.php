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

class NullFluviaClient implements FluviaClientInterface
{
    public function upsertThirdParty(
        ErpConnection $connection,
        FluviaThirdPartyPayload $payload,
        string $idempotencyKey,
    ): array {
        return [
            'fluvia_third_party_id' => 'fluvia_tp_'.substr(sha1($payload->externalId), 0, 10),
        ];
    }

    public function getActiveCashShift(ErpConnection $connection): ?array
    {
        return [
            'shift_id' => 'turno_demo_1',
            'cash_register_name' => 'Caja Principal IPS',
        ];
    }

    public function recordReceipt(
        ErpConnection $connection,
        FluviaReceiptPayload $payload,
    ): array {
        return [
            'fluvia_receipt_id' => 'fluvia_rc_'.substr(sha1($payload->idempotencyKey), 0, 10),
        ];
    }

    public function syncValidatedInvoice(
        ErpConnection $connection,
        FluviaInvoiceSyncPayload $payload,
    ): array {
        return [
            'fluvia_document_id' => 'fluvia_doc_'.substr(sha1($payload->invoiceNumber), 0, 10),
        ];
    }

    public function syncVisitingSpecialistFee(
        ErpConnection $connection,
        FluviaVisitingFeePayload $payload,
    ): array {
        return [
            'fluvia_payable_id' => 'fluvia_cxp_'.substr(sha1($payload->scheduleReference), 0, 10),
        ];
    }

    public function recordInventoryConsumption(
        ErpConnection $connection,
        FluviaInventoryConsumptionPayload $payload,
    ): array {
        return [
            'fluvia_movement_id' => 'fluvia_inv_'.substr(sha1($payload->idempotencyKey), 0, 10),
        ];
    }
}
