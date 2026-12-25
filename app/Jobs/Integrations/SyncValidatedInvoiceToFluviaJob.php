<?php

declare(strict_types=1);

namespace App\Jobs\Integrations;

use App\Contracts\Integrations\FluviaClientInterface;
use App\Data\Integrations\Fluvia\FluviaInvoiceSyncPayload;
use App\Data\Integrations\Fluvia\FluviaThirdPartyPayload;
use App\Enums\ErpSyncDirection;
use App\Enums\ErpSyncStatus;
use App\Models\ErpConnection;
use App\Models\ErpSyncLog;
use App\Models\HealthInvoice;
use App\Models\Patient;
use App\Models\PayerContract;
use App\Models\RipsTransmission;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SyncValidatedInvoiceToFluviaJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $transmissionId,
        public readonly string $idempotencyKey,
    ) {
        $this->onQueue('integrations');
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(TenantContext $tenantContext, FluviaClientInterface $fluviaClient): void
    {
        $tenant = Tenant::query()->active()->find($this->tenantId);

        if (! $tenant instanceof Tenant) {
            return;
        }

        $tenantContext->runForTenant($tenant, function () use ($fluviaClient, $tenant): void {
            setPermissionsTeamId($tenant->id);

            $connection = ErpConnection::query()->first();

            if (! $connection instanceof ErpConnection || ! $connection->canDispatch()) {
                return;
            }

            $transmission = RipsTransmission::query()
                ->with(['healthInvoice.payerContract', 'encounter.patient'])
                ->find($this->transmissionId);

            if (! $transmission instanceof RipsTransmission || $transmission->cuv_code === null) {
                return;
            }

            $invoice = $transmission->healthInvoice;
            $encounter = $transmission->encounter;
            $patient = $encounter?->patient;

            if (
                ! $invoice instanceof HealthInvoice
                || $invoice->cufe === null
                || $invoice->fluvia_document_id !== null
                || ! $patient instanceof Patient
            ) {
                return;
            }

            $timezone = $tenant->timezone !== '' ? $tenant->timezone : (string) config('clinica.display_timezone', 'America/Bogota');
            $issueDate = ($invoice->issued_at ?? now()->utc())->setTimezone($timezone)->toDateString();
            $dueDate = $invoice->due_radication_date !== null
                ? $invoice->due_radication_date->toDateString()
                : ($invoice->issued_at ?? now()->utc())->setTimezone($timezone)->addDays(30)->toDateString();

            $log = ErpSyncLog::query()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'idempotency_key' => $this->idempotencyKey,
                ],
                [
                    'direction' => ErpSyncDirection::Outbound,
                    'entity_type' => HealthInvoice::class,
                    'entity_id' => $invoice->id,
                    'endpoint' => '/api/v1/documentos-venta/sincronizar',
                    'status' => ErpSyncStatus::Queued,
                    'payload_summary' => [
                        'invoice_number' => $invoice->invoice_number,
                        'cuv_code' => $transmission->cuv_code,
                    ],
                ],
            );

            try {
                if ($patient->fluvia_third_party_id === null || $patient->fluvia_third_party_id === '') {
                    $tpPatient = $fluviaClient->upsertThirdParty(
                        $connection,
                        new FluviaThirdPartyPayload(
                            externalId: $patient->uuid,
                            documentType: $patient->document_type->value,
                            documentNumber: $patient->document_number_encrypted,
                            fullName: $patient->full_name_encrypted,
                            email: $patient->email_encrypted,
                            phone: $patient->phone_encrypted,
                            address: $patient->address_encrypted,
                        ),
                        $this->idempotencyKey.'-patient',
                    );
                    $patient->update(['fluvia_third_party_id' => $tpPatient['fluvia_third_party_id']]);
                }

                $contract = $invoice->payerContract;
                $payerThirdPartyId = (string) $patient->fluvia_third_party_id;

                if ($contract instanceof PayerContract) {
                    if ($contract->fluvia_third_party_id === null || $contract->fluvia_third_party_id === '') {
                        $tpPayer = $fluviaClient->upsertThirdParty(
                            $connection,
                            new FluviaThirdPartyPayload(
                                externalId: 'eps-'.$contract->id.'-'.$contract->payer_nit,
                                documentType: 'NIT',
                                documentNumber: $contract->payer_nit,
                                fullName: $contract->payer_name,
                                email: null,
                                phone: null,
                                address: null,
                            ),
                            $this->idempotencyKey.'-payer',
                        );
                        $contract->update(['fluvia_third_party_id' => $tpPayer['fluvia_third_party_id']]);
                    }

                    $payerThirdPartyId = (string) $contract->fluvia_third_party_id;
                }

                $subtotal = (float) $invoice->subtotal_amount;
                // Un particular no tiene pago moderador, pero lo que ya pagó en caja también descuenta la cartera.
                $copay = (float) $invoice->copay_amount > 0.0 ? (float) $invoice->copay_amount : (float) $invoice->paid_amount;
                $receivable = max(0.0, $subtotal - $copay);

                $result = $fluviaClient->syncValidatedInvoice(
                    $connection,
                    new FluviaInvoiceSyncPayload(
                        idempotencyKey: $this->idempotencyKey,
                        externalReference: $encounter->encounter_number,
                        invoiceNumber: $invoice->invoice_number,
                        issueDate: $issueDate,
                        dueDate: $dueDate,
                        payerThirdPartyId: $payerThirdPartyId,
                        patientThirdPartyId: (string) $patient->fluvia_third_party_id,
                        subtotal: $subtotal,
                        copayCollected: $copay,
                        receivableTotal: $receivable,
                        cufe: $invoice->cufe,
                        cuv: $transmission->cuv_code,
                        cucon: $contract !== null ? $contract->cucon_code : null,
                    ),
                );

                $invoice->update([
                    'fluvia_document_id' => $result['fluvia_document_id'],
                ]);

                $log->update([
                    'status' => ErpSyncStatus::Synced,
                    'http_status' => 200,
                    'fluvia_external_id' => $result['fluvia_document_id'],
                    'error_code' => null,
                    'synced_at' => now()->utc(),
                ]);
            } catch (Throwable $exception) {
                $log->update([
                    'status' => ErpSyncStatus::Failed,
                    'error_code' => class_basename($exception),
                ]);

                throw $exception;
            }
        });
    }
}
