<?php

declare(strict_types=1);

namespace App\Actions\Landlord;

use App\Enums\SaasInvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Models\LandlordBillingConnection;
use App\Models\LandlordBillingSyncLog;
use App\Models\SaasInvoice;
use App\Models\TenantSubscription;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

readonly class ProcessFluviaSaasWebhookAction
{
    public function __construct(
        private RecordSaasInvoicePaymentAction $paymentRecorder,
    ) {}

    /**
     * Procesa webhooks firmados desde la cuenta Fluvia ERP del Operador SaaS.
     * Soporta X-Fluvia-Signature y X-Fluvia-Webhook-Signature, con anti-replay <= 300s y deduplicación por event_id.
     *
     * @param  array<string, mixed>  $payload
     * @return array{status: string, duplicate: bool}
     */
    public function handle(
        string $rawBody,
        array $payload,
        string $timestampHeader,
        string $signatureHeader,
    ): array {
        $connection = LandlordBillingConnection::activeFluvia();

        if (
            ! $connection instanceof LandlordBillingConnection
            || ! $connection->is_active
            || ! is_string($connection->webhook_secret_encrypted)
            || $connection->webhook_secret_encrypted === ''
        ) {
            throw new HttpException(403, 'Conexión de webhook Fluvia SaaS no configurada o inactiva.');
        }

        if (! ctype_digit($timestampHeader)) {
            throw new HttpException(401, 'Cabecera X-Fluvia-Timestamp inválida.');
        }

        $tolerance = (int) config('services.fluvia_saas.webhook_tolerance_seconds', 300);

        if (abs(now()->getTimestamp() - (int) $timestampHeader) > $tolerance) {
            throw new HttpException(401, 'Timestamp de webhook expirado (protección anti-replay).');
        }

        $secret = $connection->webhook_secret_encrypted;
        $expectedTimestamped = hash_hmac('sha256', $timestampHeader.'.'.$rawBody, $secret);
        $expectedRaw = hash_hmac('sha256', $rawBody, $secret);
        $provided = str_starts_with($signatureHeader, 'sha256=')
            ? substr($signatureHeader, 7)
            : $signatureHeader;

        if (! hash_equals($expectedTimestamped, $provided) && ! hash_equals($expectedRaw, $provided)) {
            throw new HttpException(401, 'Firma HMAC de webhook Fluvia SaaS inválida.');
        }

        $eventId = trim((string) ($payload['event_id'] ?? ''));
        $eventType = trim((string) ($payload['event'] ?? ''));

        if ($eventId === '' || $eventType === '') {
            throw new HttpException(422, 'Payload de webhook sin event_id o event.');
        }

        return DB::transaction(function () use ($eventId, $eventType, $payload): array {
            $alreadyProcessed = LandlordBillingSyncLog::query()
                ->where('event_id', $eventId)
                ->lockForUpdate()
                ->exists();

            if ($alreadyProcessed) {
                return ['status' => 'duplicate_ignored', 'duplicate' => true];
            }

            $invoiceNumber = is_string($payload['invoice_number'] ?? null) ? trim($payload['invoice_number']) : null;
            $fluviaInvoiceId = is_string($payload['fluvia_invoice_id'] ?? null)
                ? trim($payload['fluvia_invoice_id'])
                : (is_string($payload['fluvia_document_id'] ?? null) ? trim($payload['fluvia_document_id']) : null);
            $externalRef = is_string($payload['external_reference'] ?? null) ? trim($payload['external_reference']) : null;

            $invoice = $this->resolveInvoice($fluviaInvoiceId, $invoiceNumber, $externalRef);

            if ($invoice instanceof SaasInvoice) {
                $paidAmount = is_numeric($payload['paid_amount'] ?? null) ? (float) $payload['paid_amount'] : null;
                $reference = is_string($payload['payment_reference'] ?? null) ? trim($payload['payment_reference']) : $eventId;

                if (in_array($eventType, ['saas.factura_pagada', 'cartera.factura_pagada'], true)) {
                    $this->paymentRecorder->handle(
                        invoice: $invoice,
                        paidAmount: $paidAmount,
                        markFullPaid: true,
                        paymentReference: $reference,
                        actor: null,
                        source: 'fluvia_webhook',
                    );
                } elseif (in_array($eventType, ['saas.abono_registrado', 'cartera.abono_registrado'], true) && $paidAmount !== null) {
                    $this->paymentRecorder->handle(
                        invoice: $invoice,
                        paidAmount: $paidAmount,
                        markFullPaid: false,
                        paymentReference: $reference,
                        actor: null,
                        source: 'fluvia_webhook',
                    );
                } elseif (in_array($eventType, ['saas.factura_vencida', 'cartera.factura_vencida'], true)) {
                    $this->markInvoiceOverdueWithGrace($invoice);
                } elseif (in_array($eventType, ['saas.factura_anulada', 'cartera.factura_anulada'], true)) {
                    $this->paymentRecorder->markVoided($invoice, actor: null, source: 'fluvia_webhook');
                }
            }

            LandlordBillingSyncLog::query()->create([
                'tenant_id' => $invoice?->tenant_id,
                'saas_invoice_id' => $invoice?->id,
                'idempotency_key' => 'wh-saas-'.$eventId,
                'event_id' => $eventId,
                'direction' => 'inbound',
                'endpoint' => $eventType,
                'status' => 'synced',
                'http_status' => 200,
                'payload_summary' => [
                    'event' => $eventType,
                    'invoice_number' => $invoiceNumber,
                    'matched_invoice_id' => $invoice?->id,
                ],
                'synced_at' => now()->utc(),
            ]);

            return ['status' => 'processed', 'duplicate' => false];
        });
    }

    private function resolveInvoice(?string $fluviaId, ?string $invoiceNumber, ?string $externalRef): ?SaasInvoice
    {
        if ($fluviaId !== null && $fluviaId !== '') {
            $match = SaasInvoice::query()->where('fluvia_invoice_id', $fluviaId)->first();
            if ($match instanceof SaasInvoice) {
                return $match;
            }
        }

        if ($invoiceNumber !== null && $invoiceNumber !== '') {
            $match = SaasInvoice::query()->where('invoice_number', $invoiceNumber)->first();
            if ($match instanceof SaasInvoice) {
                return $match;
            }
        }

        if ($externalRef !== null && $externalRef !== '') {
            return SaasInvoice::query()->where('uuid', $externalRef)->first();
        }

        return null;
    }

    private function markInvoiceOverdueWithGrace(SaasInvoice $invoice): void
    {
        if ($invoice->status->isSettled()) {
            return;
        }

        $invoice->update(['status' => SaasInvoiceStatus::Overdue]);

        $subscription = TenantSubscription::query()->with('plan')->lockForUpdate()->find($invoice->tenant_subscription_id);

        if ($subscription instanceof TenantSubscription && $subscription->status !== SubscriptionStatus::Suspended) {
            $graceDays = $subscription->effectiveGraceDays();
            $subscription->update([
                'status' => SubscriptionStatus::PastDue,
                'grace_ends_at' => $subscription->grace_ends_at ?? $invoice->due_date->endOfDay()->utc()->addDays($graceDays),
            ]);
        }
    }
}
