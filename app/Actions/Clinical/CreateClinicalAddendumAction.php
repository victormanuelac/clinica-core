<?php

declare(strict_types=1);

namespace App\Actions\Clinical;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Models\ClinicalAddendum;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalEvolution;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

readonly class CreateClinicalAddendumAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
    ) {}

    /**
     * @param  array{reason: string, addendum_text: string}  $data
     */
    public function handle(ClinicalEncounter $encounter, array $data, User $actor): ClinicalAddendum
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null || $encounter->tenant_id !== $tenantId) {
            throw new RuntimeException('No hay clínica activa válida para registrar la nota aclaratoria.');
        }

        $reason = trim($data['reason']);
        $text = trim($data['addendum_text']);

        if ($reason === '' || $text === '') {
            throw ValidationException::withMessages([
                'addendum_text' => 'El motivo y el contenido de la nota aclaratoria son obligatorios.',
            ]);
        }

        return DB::transaction(function () use ($encounter, $reason, $text, $actor, $tenantId): ClinicalAddendum {
            $lockedEncounter = ClinicalEncounter::query()
                ->lockForUpdate()
                ->findOrFail($encounter->id);

            if (! $lockedEncounter->isClosed()) {
                throw ValidationException::withMessages([
                    'encounter' => 'Las notas aclaratorias solo se registran sobre atenciones cerradas y firmadas.',
                ]);
            }

            $evolution = ClinicalEvolution::query()
                ->where('encounter_id', $lockedEncounter->id)
                ->firstOrFail();

            $createdAtIso = now()->utc()->toIso8601String();
            $hash = hash('sha256', json_encode([
                'parent_hash' => $lockedEncounter->integrity_hash_sha256,
                'encounter_uuid' => $lockedEncounter->uuid,
                'author_user_id' => $actor->id,
                'reason' => $reason,
                'text' => $text,
                'created_at' => $createdAtIso,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $addendum = ClinicalAddendum::query()->create([
                'tenant_id' => $tenantId,
                'evolution_id' => $evolution->id,
                'encounter_id' => $lockedEncounter->id,
                'author_user_id' => $actor->id,
                'reason' => $reason,
                'addendum_text_encrypted' => $text,
                'integrity_hash_sha256' => $hash,
            ]);

            $this->auditLog->handle(
                action: AuditAction::Addendum,
                auditable: $addendum,
                actor: $actor,
                metadata: [
                    'encounter_uuid' => $lockedEncounter->uuid,
                    'addendum_id' => $addendum->id,
                    'integrity_hash_sha256' => $hash,
                ],
                tenantId: $tenantId,
            );

            return $addendum->load('author');
        });
    }
}
