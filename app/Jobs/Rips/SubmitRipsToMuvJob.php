<?php

declare(strict_types=1);

namespace App\Jobs\Rips;

use App\Actions\Audit\RecordAuditLogAction;
use App\Contracts\Rips\MuvClientInterface;
use App\Enums\AuditAction;
use App\Enums\MuvStatus;
use App\Enums\ValidationSeverity;
use App\Jobs\Integrations\SyncValidatedInvoiceToFluviaJob;
use App\Models\ErpConnection;
use App\Models\RipsTransmission;
use App\Models\RipsValidationError;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Rips\MuvErrorTranslator;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class SubmitRipsToMuvJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $transmissionId,
        public readonly int $actorId,
    ) {
        $this->onQueue('rips');
    }

    /**
     * Backoff exponencial ante indisponibilidad temporal del MUV (30s, 2m, 10m).
     *
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(
        TenantContext $tenantContext,
        MuvClientInterface $muvClient,
        MuvErrorTranslator $translator,
        RecordAuditLogAction $auditLog,
    ): void {
        $tenant = Tenant::query()->active()->find($this->tenantId);

        if (! $tenant instanceof Tenant) {
            return;
        }

        $tenantContext->runForTenant($tenant, function () use ($tenant, $muvClient, $translator, $auditLog): void {
            setPermissionsTeamId($tenant->id);

            $transmission = RipsTransmission::query()
                ->with(['healthInvoice'])
                ->find($this->transmissionId);

            if (! $transmission instanceof RipsTransmission || $transmission->json_storage_path === null) {
                return;
            }

            if (! Storage::disk('local')->exists($transmission->json_storage_path)) {
                throw new RuntimeException('El archivo JSON RIPS cifrado no está disponible para transmisión al MUV.');
            }

            $rawEncryptedJson = Storage::disk('local')->get($transmission->json_storage_path);
            $ripsJson = Crypt::decryptString($rawEncryptedJson);

            $invoice = $transmission->healthInvoice;
            $fevXml = null;

            if ($invoice !== null && $invoice->xml_storage_path !== null && Storage::disk('local')->exists($invoice->xml_storage_path)) {
                $fevXml = Crypt::decryptString(Storage::disk('local')->get($invoice->xml_storage_path));
            }

            $result = $muvClient->submitPackage(
                tenant: $tenant,
                transmission: $transmission,
                ripsJson: $ripsJson,
                fevXml: $fevXml,
            );

            $actor = User::query()->find($this->actorId);

            DB::transaction(function () use ($tenant, $transmission, $result, $translator, $auditLog, $actor): void {
                $locked = RipsTransmission::query()
                    ->lockForUpdate()
                    ->findOrFail($transmission->id);

                $attempts = $locked->attempt_count + 1;

                if ($result->validated && $result->cuvCode !== null) {
                    $ackPath = $locked->cuv_ack_storage_path;

                    if ($result->ackPayloadJson !== null && $result->ackPayloadJson !== '') {
                        $ackPath = sprintf('rips/%d/cuv-%s.json.enc', $tenant->id, $locked->uuid);
                        Storage::disk('local')->put($ackPath, Crypt::encryptString($result->ackPayloadJson));
                    }

                    $locked->update([
                        'muv_status' => MuvStatus::Validated,
                        'cuv_code' => $result->cuvCode,
                        'cuv_ack_storage_path' => $ackPath,
                        'validated_at' => now()->utc(),
                        'attempt_count' => $attempts,
                        'last_error_summary' => null,
                    ]);

                    $locked->validationErrors()->update(['is_resolved' => true]);

                    $erpConnection = ErpConnection::query()->first();

                    if (
                        $erpConnection instanceof ErpConnection
                        && $erpConnection->canDispatch()
                        && $locked->healthInvoice !== null
                        && $locked->healthInvoice->cufe !== null
                    ) {
                        SyncValidatedInvoiceToFluviaJob::dispatch(
                            $tenant->id,
                            $locked->id,
                            'inv-'.$locked->uuid,
                        )->afterCommit();
                    }
                } else {
                    $locked->update([
                        'muv_status' => MuvStatus::Rejected,
                        'cuv_code' => null,
                        'attempt_count' => $attempts,
                        'last_error_summary' => mb_substr($result->officialMessage, 0, 480),
                    ]);

                    $locked->validationErrors()->where('is_resolved', false)->delete();

                    $errors = $result->errors !== []
                        ? $result->errors
                        : [[
                            'rule_code' => 'MUV001',
                            'severity' => 'error',
                            'field_path' => 'usuarios',
                            'muv_message' => $result->officialMessage,
                        ]];

                    foreach ($errors as $rawError) {
                        $translated = $translator->translate($rawError);

                        RipsValidationError::query()->create([
                            'tenant_id' => $tenant->id,
                            'rips_transmission_id' => $locked->id,
                            'rule_code' => $translated['rule_code'],
                            'severity' => ValidationSeverity::from($translated['severity']),
                            'field_path' => $translated['field_path'],
                            'muv_message' => $translated['muv_message'],
                            'friendly_hint' => $translated['friendly_hint'],
                            'is_resolved' => false,
                        ]);
                    }
                }

                if ($actor instanceof User) {
                    $auditLog->handle(
                        action: AuditAction::RipsSubmit,
                        auditable: $locked,
                        actor: $actor,
                        metadata: [
                            'transmission_uuid' => $locked->uuid,
                            'muv_status' => $locked->muv_status->value,
                            'cuv_code' => $locked->cuv_code,
                            'attempt_count' => $attempts,
                        ],
                        tenantId: $tenant->id,
                    );
                }
            });
        });
    }
}
