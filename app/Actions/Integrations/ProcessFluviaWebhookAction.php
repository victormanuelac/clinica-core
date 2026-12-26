<?php

declare(strict_types=1);

namespace App\Actions\Integrations;

use App\Enums\ErpSyncDirection;
use App\Enums\ErpSyncStatus;
use App\Models\ErpConnection;
use App\Models\ErpSyncLog;
use App\Models\HealthInvoice;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

readonly class ProcessFluviaWebhookAction
{
    public function __construct(
        private TenantContext $tenantContext,
    ) {}

    /**
     * Procesa un webhook entrante de Fluvia ERP validando HMAC-SHA256, anti-replay e idempotencia.
     *
     * @param  array<string, mixed>  $payload
     * @return array{status: string, duplicate: bool}
     */
    public function handle(
        Tenant $tenant,
        string $rawBody,
        array $payload,
        string $timestampHeader,
        string $signatureHeader,
    ): array {
        return $this->tenantContext->runForTenant($tenant, function () use (
            $tenant,
            $rawBody,
            $payload,
            $timestampHeader,
            $signatureHeader,
        ): array {
            $connection = ErpConnection::query()->first();

            if (
                ! $connection instanceof ErpConnection
                || ! $connection->is_active
                || ! is_string($connection->webhook_secret_encrypted)
                || $connection->webhook_secret_encrypted === ''
            ) {
                throw new HttpException(403, 'Conexión de webhook Fluvia no configurada o inactiva.');
            }

            if (! ctype_digit($timestampHeader)) {
                throw new HttpException(401, 'Cabecera de timestamp inválida.');
            }

            $tolerance = (int) config('services.fluvia.webhook_tolerance_seconds', 300);
            $timestamp = (int) $timestampHeader;

            if (abs(now()->getTimestamp() - $timestamp) > $tolerance) {
                throw new HttpException(401, 'Timestamp de webhook expirado (protección anti-replay).');
            }

            $expectedSignature = hash_hmac('sha256', $timestampHeader.'.'.$rawBody, $connection->webhook_secret_encrypted);
            $normalizedProvided = str_starts_with($signatureHeader, 'sha256=')
                ? substr($signatureHeader, 7)
                : $signatureHeader;

            if (! hash_equals($expectedSignature, $normalizedProvided)) {
                throw new HttpException(401, 'Firma HMAC de webhook inválida.');
            }

            $eventId = trim((string) ($payload['event_id'] ?? ''));
            $eventType = trim((string) ($payload['event'] ?? ''));

            if ($eventId === '' || $eventType === '') {
                throw new HttpException(422, 'Payload de webhook sin event_id o event.');
            }

            return DB::transaction(function () use ($tenant, $connection, $eventId, $eventType, $payload): array {
                $existing = ErpSyncLog::query()
                    ->where('event_id', $eventId)
                    ->lockForUpdate()
                    ->first();

                if ($existing instanceof ErpSyncLog) {
                    return ['status' => 'duplicate_ignored', 'duplicate' => true];
                }

                $invoiceNumber = is_string($payload['invoice_number'] ?? null) ? trim($payload['invoice_number']) : null;
                $paidAmount = is_numeric($payload['paid_amount'] ?? null) ? (float) $payload['paid_amount'] : null;

                if (in_array($eventType, ['cartera.abono_registrado', 'cartera.factura_pagada'], true) && $invoiceNumber !== null && $invoiceNumber !== '') {
                    $invoice = HealthInvoice::query()
                        ->where('invoice_number', $invoiceNumber)
                        ->lockForUpdate()
                        ->first();

                    if ($invoice instanceof HealthInvoice) {
                        if ($eventType === 'cartera.factura_pagada') {
                            $invoice->update([
                                'paid_amount' => number_format((float) $invoice->total_amount, 2, '.', ''),
                            ]);
                        } elseif ($paidAmount !== null) {
                            // Fluvia envía el total recaudado hasta ahora, no el abono; un aviso atrasado no lo reduce.
                            $newPaid = min(
                                (float) $invoice->total_amount,
                                max((float) $invoice->paid_amount, $paidAmount),
                            );

                            $invoice->update([
                                'paid_amount' => number_format($newPaid, 2, '.', ''),
                            ]);
                        }
                    }
                } elseif ($eventType === 'caja.turno_cerrado') {
                    $connection->update([
                        'cash_shift_open' => false,
                        'last_cash_alert_at' => now()->utc(),
                    ]);
                } elseif ($eventType === 'inventario.stock_bajo') {
                    $itemName = is_string($payload['item_name'] ?? null) ? trim($payload['item_name']) : 'Insumo clínico';
                    $connection->update([
                        'last_low_stock_alert' => mb_substr($itemName, 0, 240),
                    ]);
                }

                ErpSyncLog::query()->create([
                    'tenant_id' => $tenant->id,
                    'idempotency_key' => 'wh-'.$eventId,
                    'event_id' => $eventId,
                    'direction' => ErpSyncDirection::Inbound,
                    'entity_type' => 'fluvia_webhook',
                    'endpoint' => $eventType,
                    'status' => ErpSyncStatus::Synced,
                    'http_status' => 200,
                    'payload_summary' => [
                        'event' => $eventType,
                        'invoice_number' => $invoiceNumber,
                    ],
                    'synced_at' => now()->utc(),
                ]);

                return ['status' => 'processed', 'duplicate' => false];
            });
        });
    }
}
