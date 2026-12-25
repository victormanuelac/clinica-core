<?php

declare(strict_types=1);

namespace App\Actions\Clinical;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Enums\ClinicalDocumentType;
use App\Models\ClinicalDocumentToken;
use App\Models\ClinicalEncounter;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

readonly class IssueClinicalDocumentAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
    ) {}

    public function handle(
        ClinicalEncounter $encounter,
        ClinicalDocumentType $documentType,
        User $actor,
    ): ClinicalDocumentToken {
        $tenant = $this->tenantContext->get();

        if ($tenant === null || $encounter->tenant_id !== $tenant->id) {
            throw new RuntimeException('No hay clínica activa válida para emitir documentos clínicos.');
        }

        if ($documentType === ClinicalDocumentType::Prescription && ! $encounter->encounter_type->allowsPrescriptions()) {
            throw new RuntimeException('La teleorientación no habilita emisión de fórmulas médicas (Res. 1644 de 2026).');
        }

        return DB::transaction(function () use ($encounter, $documentType, $actor, $tenant): ClinicalDocumentToken {
            $lockedEncounter = ClinicalEncounter::query()
                ->with(['professional', 'evolution'])
                ->lockForUpdate()
                ->findOrFail($encounter->id);

            $sequence = ClinicalDocumentToken::query()
                ->where('tenant_id', $tenant->id)
                ->where('document_type', $documentType->value)
                ->lockForUpdate()
                ->count() + 1;

            $documentNumber = sprintf('%s-%s-%05d', $documentType->codePrefix(), now()->format('Y'), $sequence);
            $issuedAt = now()->utc();
            $professional = $lockedEncounter->professional;
            $rethus = $professional !== null ? $professional->rethus_number : 'RETHUS-PENDIENTE';

            $docHash = hash('sha256', json_encode([
                'tenant_id' => $tenant->id,
                'reps_code' => $tenant->reps_code,
                'encounter_uuid' => $lockedEncounter->uuid,
                'document_type' => $documentType->value,
                'document_number' => $documentNumber,
                'rethus' => $rethus,
                'encounter_hash' => $lockedEncounter->integrity_hash_sha256,
                'issued_at' => $issuedAt->toIso8601String(),
            ], JSON_THROW_ON_ERROR));

            $ttlDays = config('clinica.documents.token_ttl_days');
            $expiresAt = is_int($ttlDays) && $ttlDays > 0 ? $issuedAt->addDays($ttlDays) : null;

            $token = ClinicalDocumentToken::query()->create([
                'tenant_id' => $tenant->id,
                'token' => Str::random(40),
                'encounter_id' => $lockedEncounter->id,
                'document_type' => $documentType,
                'document_number' => $documentNumber,
                'issued_by_user_id' => $actor->id,
                'clinic_reps_code' => $tenant->reps_code,
                'professional_rethus' => $rethus,
                'document_hash_sha256' => $docHash,
                'issued_at' => $issuedAt,
                'expires_at' => $expiresAt,
            ]);

            $this->auditLog->handle(
                action: AuditAction::Export,
                auditable: $lockedEncounter,
                actor: $actor,
                metadata: [
                    'encounter_uuid' => $lockedEncounter->uuid,
                    'document_type' => $documentType->value,
                    'document_number' => $documentNumber,
                    'document_token_id' => $token->id,
                ],
                tenantId: $tenant->id,
            );

            return $token;
        });
    }
}
