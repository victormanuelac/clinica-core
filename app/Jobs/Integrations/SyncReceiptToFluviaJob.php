<?php

declare(strict_types=1);

namespace App\Jobs\Integrations;

use App\Contracts\Integrations\FluviaClientInterface;
use App\Data\Integrations\Fluvia\FluviaReceiptPayload;
use App\Data\Integrations\Fluvia\FluviaThirdPartyPayload;
use App\Enums\ErpSyncDirection;
use App\Enums\ErpSyncStatus;
use App\Models\Appointment;
use App\Models\ErpConnection;
use App\Models\ErpSyncLog;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

class SyncReceiptToFluviaJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $appointmentId,
        public readonly string $paymentMethod,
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
            $connection = ErpConnection::query()->first();

            if (! $connection instanceof ErpConnection || ! $connection->canDispatch()) {
                return;
            }

            $appointment = Appointment::query()->with('patient')->find($this->appointmentId);

            if (! $appointment instanceof Appointment || $appointment->patient === null || (float) $appointment->copay_amount <= 0.0) {
                return;
            }

            $patient = $appointment->patient;

            $log = ErpSyncLog::query()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'idempotency_key' => $this->idempotencyKey,
                ],
                [
                    'direction' => ErpSyncDirection::Outbound,
                    'entity_type' => Appointment::class,
                    'entity_id' => $appointment->id,
                    'endpoint' => '/api/v1/recaudos',
                    'status' => ErpSyncStatus::Queued,
                    'payload_summary' => [
                        'appointment_code' => $appointment->appointment_code,
                        'amount' => (float) $appointment->copay_amount,
                        'payment_method' => $this->paymentMethod,
                    ],
                ],
            );

            try {
                if ($patient->fluvia_third_party_id === null || $patient->fluvia_third_party_id === '') {
                    $tpResult = $fluviaClient->upsertThirdParty(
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
                        $this->idempotencyKey.'-tp',
                    );
                    $patient->update(['fluvia_third_party_id' => $tpResult['fluvia_third_party_id']]);
                }

                $shift = $fluviaClient->getActiveCashShift($connection);

                if ($shift === null) {
                    $connection->update(['cash_shift_open' => false]);

                    throw new RuntimeException('No hay turno de caja activo abierto en Fluvia ERP.');
                }

                $connection->update(['cash_shift_open' => true]);

                $receiptResult = $fluviaClient->recordReceipt(
                    $connection,
                    new FluviaReceiptPayload(
                        idempotencyKey: $this->idempotencyKey,
                        externalReference: $appointment->appointment_code,
                        patientThirdPartyId: (string) $patient->fluvia_third_party_id,
                        amount: (float) $appointment->copay_amount,
                        paymentMethod: $this->paymentMethod,
                        shiftId: $shift['shift_id'],
                        collectedAtIso: now()->setTimezone($tenant->timezone)->toIso8601String(),
                    ),
                );

                $log->update([
                    'status' => ErpSyncStatus::Synced,
                    'http_status' => 200,
                    'fluvia_external_id' => $receiptResult['fluvia_receipt_id'],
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
