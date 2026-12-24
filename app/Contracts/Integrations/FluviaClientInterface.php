<?php

declare(strict_types=1);

namespace App\Contracts\Integrations;

use App\Data\Integrations\Fluvia\FluviaInventoryConsumptionPayload;
use App\Data\Integrations\Fluvia\FluviaInvoiceSyncPayload;
use App\Data\Integrations\Fluvia\FluviaReceiptPayload;
use App\Data\Integrations\Fluvia\FluviaThirdPartyPayload;
use App\Data\Integrations\Fluvia\FluviaVisitingFeePayload;
use App\Models\ErpConnection;

interface FluviaClientInterface
{
    /**
     * @return array{fluvia_third_party_id: string}
     */
    public function upsertThirdParty(
        ErpConnection $connection,
        FluviaThirdPartyPayload $payload,
        string $idempotencyKey,
    ): array;

    /**
     * @return array{shift_id: string, cash_register_name: string}|null
     */
    public function getActiveCashShift(ErpConnection $connection): ?array;

    /**
     * @return array{fluvia_receipt_id: string}
     */
    public function recordReceipt(
        ErpConnection $connection,
        FluviaReceiptPayload $payload,
    ): array;

    /**
     * @return array{fluvia_document_id: string}
     */
    public function syncValidatedInvoice(
        ErpConnection $connection,
        FluviaInvoiceSyncPayload $payload,
    ): array;

    /**
     * @return array{fluvia_payable_id: string}
     */
    public function syncVisitingSpecialistFee(
        ErpConnection $connection,
        FluviaVisitingFeePayload $payload,
    ): array;

    /**
     * @return array{fluvia_movement_id: string}
     */
    public function recordInventoryConsumption(
        ErpConnection $connection,
        FluviaInventoryConsumptionPayload $payload,
    ): array;
}
