<?php

declare(strict_types=1);

namespace App\Actions\Clinical;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Models\ClinicalEncounter;
use App\Models\InformedConsent;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

readonly class SignInformedConsentAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
    ) {}

    /**
     * @param  array{
     *     procedure_name: string,
     *     consent_content: string,
     *     signer_name: string,
     *     accepted_by_patient: bool,
     * }  $data
     */
    public function handle(ClinicalEncounter $encounter, array $data, User $actor): InformedConsent
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null || $encounter->tenant_id !== $tenantId) {
            throw new RuntimeException('No hay clínica activa válida para firmar el consentimiento informado.');
        }

        if (! $data['accepted_by_patient']) {
            throw ValidationException::withMessages([
                'accepted_by_patient' => 'Debe registrar la aceptación explícita del paciente o su representante.',
            ]);
        }

        $procedureName = trim($data['procedure_name']);
        $content = trim($data['consent_content']);
        $signerName = trim($data['signer_name']);

        if ($procedureName === '' || $content === '' || $signerName === '') {
            throw ValidationException::withMessages([
                'consent_content' => 'Procedimiento, contenido y nombre del firmante son obligatorios.',
            ]);
        }

        return DB::transaction(function () use ($encounter, $procedureName, $content, $signerName, $actor, $tenantId): InformedConsent {
            $lockedEncounter = ClinicalEncounter::query()->findOrFail($encounter->id);
            $uuid = (string) Str::uuid();
            $signedAt = now()->utc();

            $hash = hash('sha256', json_encode([
                'tenant_id' => $tenantId,
                'consent_uuid' => $uuid,
                'encounter_uuid' => $lockedEncounter->uuid,
                'procedure_name' => $procedureName,
                'consent_content' => $content,
                'signer_name' => $signerName,
                'signed_at' => $signedAt->toIso8601String(),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $storagePath = sprintf('consents/%d/%s.enc', $tenantId, $uuid);
            $encryptedArchive = Crypt::encryptString(json_encode([
                'uuid' => $uuid,
                'encounter_number' => $lockedEncounter->encounter_number,
                'procedure_name' => $procedureName,
                'consent_content' => $content,
                'signer_name' => $signerName,
                'signed_at' => $signedAt->toIso8601String(),
                'integrity_hash_sha256' => $hash,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            Storage::disk('local')->put($storagePath, $encryptedArchive);

            $consent = InformedConsent::query()->create([
                'tenant_id' => $tenantId,
                'uuid' => $uuid,
                'encounter_id' => $lockedEncounter->id,
                'patient_id' => $lockedEncounter->patient_id,
                'professional_id' => $lockedEncounter->professional_id,
                'procedure_name' => $procedureName,
                'consent_content_encrypted' => $content,
                'signer_name_encrypted' => $signerName,
                'accepted_by_patient' => true,
                'signed_at' => $signedAt,
                'integrity_hash_sha256' => $hash,
                'storage_path' => $storagePath,
            ]);

            $this->auditLog->handle(
                action: AuditAction::Create,
                auditable: $consent,
                actor: $actor,
                metadata: [
                    'consent_uuid' => $consent->uuid,
                    'encounter_uuid' => $lockedEncounter->uuid,
                    'integrity_hash_sha256' => $hash,
                ],
                tenantId: $tenantId,
            );

            return $consent;
        });
    }
}
