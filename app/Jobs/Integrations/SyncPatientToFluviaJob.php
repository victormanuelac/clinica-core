<?php

declare(strict_types=1);

namespace App\Jobs\Integrations;

use App\Contracts\Integrations\FluviaClientInterface;
use App\Data\Integrations\Fluvia\FluviaThirdPartyPayload;
use App\Enums\ErpSyncDirection;
use App\Enums\ErpSyncStatus;
use App\Models\ErpConnection;
use App\Models\ErpSyncLog;
use App\Models\Patient;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SyncPatientToFluviaJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $patientId,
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

            $patient = Patient::query()->find($this->patientId);

            if (! $patient instanceof Patient) {
                return;
            }

            // Ley 1581: enviar únicamente campos fiscales y administrativos (CERO alergias, notas ni diagnósticos).
            $payload = new FluviaThirdPartyPayload(
                externalId: $patient->uuid,
                documentType: $patient->document_type->value,
                documentNumber: $patient->document_number_encrypted,
                fullName: $patient->full_name_encrypted,
                email: $patient->email_encrypted,
                phone: $patient->phone_encrypted,
                address: $patient->address_encrypted,
            );

            $log = ErpSyncLog::query()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'idempotency_key' => $this->idempotencyKey,
                ],
                [
                    'direction' => ErpSyncDirection::Outbound,
                    'entity_type' => Patient::class,
                    'entity_id' => $patient->id,
                    'endpoint' => '/api/v1/terceros/upsert',
                    'status' => ErpSyncStatus::Queued,
                    'payload_summary' => ['patient_uuid' => $patient->uuid],
                ],
            );

            try {
                $result = $fluviaClient->upsertThirdParty($connection, $payload, $this->idempotencyKey);
                $thirdPartyId = $result['fluvia_third_party_id'];

                $patient->update(['fluvia_third_party_id' => $thirdPartyId]);

                $log->update([
                    'status' => ErpSyncStatus::Synced,
                    'http_status' => 200,
                    'fluvia_external_id' => $thirdPartyId,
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
