<?php

declare(strict_types=1);

namespace App\Actions\Clinical;

use App\Actions\Audit\RecordAuditLogAction;
use App\Actions\Rips\GenerateAndPrevalidateRipsAction;
use App\Enums\AppointmentStatus;
use App\Enums\AuditAction;
use App\Enums\EncounterStatus;
use App\Enums\RipsOperationType;
use App\Models\Appointment;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalEvolution;
use App\Models\RipsTransmission;
use App\Models\User;
use App\Services\Tenancy\TenantFeatureService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

readonly class CloseClinicalEncounterAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
        private GenerateAndPrevalidateRipsAction $ripsGenerator,
        private TenantFeatureService $featureService,
    ) {}

    public function handle(ClinicalEncounter $encounter, User $actor): ClinicalEncounter
    {
        $tenant = $this->tenantContext->get();

        if ($tenant === null || $encounter->tenant_id !== $tenant->id) {
            throw new RuntimeException('No hay clínica activa válida para firmar y cerrar la atención.');
        }

        $tenantId = $tenant->id;

        $closedEncounter = DB::transaction(function () use ($encounter, $actor, $tenantId): ClinicalEncounter {
            $lockedEncounter = ClinicalEncounter::query()
                ->with(['patient', 'professional', 'diagnoses', 'procedures'])
                ->lockForUpdate()
                ->findOrFail($encounter->id);

            if ($lockedEncounter->isClosed()) {
                throw ValidationException::withMessages([
                    'encounter' => 'Esta atención clínica ya fue firmada y cerrada previamente.',
                ]);
            }

            if (! $lockedEncounter->isResponsibility($actor)) {
                throw new AuthorizationException('Solo el profesional responsable puede firmar y cerrar esta atención clínica.');
            }

            $evolution = ClinicalEvolution::query()
                ->where('encounter_id', $lockedEncounter->id)
                ->lockForUpdate()
                ->first();

            if (! $evolution instanceof ClinicalEvolution || $this->isEvolutionEmpty($evolution)) {
                throw ValidationException::withMessages([
                    'subjective' => 'Debe documentar al menos el motivo de consulta o la evolución SOAP antes de firmar.',
                ]);
            }

            if ($lockedEncounter->diagnoses->isEmpty()) {
                throw ValidationException::withMessages([
                    'diagnoses' => 'Debe asociar al menos un diagnóstico CIE-10 o CIE-11 antes de cerrar la atención (Res. 948/2026).',
                ]);
            }

            $closedAt = now()->utc();

            $canonicalPayload = [
                'tenant_id' => $tenantId,
                'encounter_uuid' => $lockedEncounter->uuid,
                'encounter_number' => $lockedEncounter->encounter_number,
                'patient_uuid' => $lockedEncounter->patient?->uuid,
                'professional_rethus' => $lockedEncounter->professional?->rethus_number,
                'closed_by_user_id' => $actor->id,
                'closed_at' => $closedAt->toIso8601String(),
                'soap' => [
                    'chief_complaint' => $evolution->chief_complaint_encrypted,
                    'subjective' => $evolution->subjective_encrypted,
                    'objective' => $evolution->objective_encrypted,
                    'analysis' => $evolution->analysis_encrypted,
                    'plan' => $evolution->plan_encrypted,
                    'vital_signs' => $evolution->vital_signs,
                    'prescriptions' => $evolution->prescriptions_encrypted,
                    'orders' => $evolution->orders_encrypted,
                ],
                'diagnoses' => $lockedEncounter->diagnoses
                    ->map(static fn ($d): array => [
                        'role' => $d->diagnosis_role->value,
                        'system' => $d->system->value,
                        'code' => $d->code,
                        'confirmation' => $d->confirmation_type->value,
                    ])
                    ->values()
                    ->all(),
                'procedures' => $lockedEncounter->procedures
                    ->map(static fn ($p): array => [
                        'cups' => $p->cups_code,
                        'quantity' => $p->quantity,
                    ])
                    ->values()
                    ->all(),
            ];

            $integrityHash = hash('sha256', json_encode($canonicalPayload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $evolution->update([
                'is_locked' => true,
                'signed_at' => $closedAt,
            ]);

            $lockedEncounter->update([
                'status' => EncounterStatus::ClosedSigned,
                'closed_at' => $closedAt,
                'closed_by_user_id' => $actor->id,
                'integrity_hash_sha256' => $integrityHash,
            ]);

            if ($lockedEncounter->appointment_id !== null) {
                $appointment = Appointment::query()
                    ->lockForUpdate()
                    ->find($lockedEncounter->appointment_id);

                if ($appointment instanceof Appointment && $appointment->status !== AppointmentStatus::Cancelled) {
                    $appointment->update(['status' => AppointmentStatus::Completed]);
                }
            }

            $this->auditLog->handle(
                action: AuditAction::Sign,
                auditable: $lockedEncounter,
                actor: $actor,
                metadata: [
                    'encounter_uuid' => $lockedEncounter->uuid,
                    'encounter_number' => $lockedEncounter->encounter_number,
                    'integrity_hash_sha256' => $integrityHash,
                ],
                tenantId: $tenantId,
            );

            return $lockedEncounter->load([
                'patient',
                'professional.user',
                'payerContract',
                'evolution',
                'diagnoses',
                'procedures',
                'addenda.author',
            ]);
        });

        // HU-09: pre-generar borrador JSON RIPS automáticamente al cerrar una atención con procedimientos CUPS si el plan habilita RIPS/MUV.
        if (
            $this->featureService->hasFeature($tenant, 'rips_muv')
            && $closedEncounter->procedures->isNotEmpty()
            && ! RipsTransmission::query()->where('encounter_id', $closedEncounter->id)->exists()
        ) {
            try {
                $this->ripsGenerator->handle(
                    encounter: $closedEncounter,
                    operationType: RipsOperationType::RipsSinFactura,
                    actor: $actor,
                );
            } catch (Throwable) {
                // Degradación controlada: la pre-generación RIPS nunca debe revertir el cierre clínico firmado.
            }
        }

        return $closedEncounter;
    }

    private function isEvolutionEmpty(ClinicalEvolution $evolution): bool
    {
        return trim((string) $evolution->chief_complaint_encrypted) === ''
            && trim((string) $evolution->subjective_encrypted) === ''
            && trim((string) $evolution->objective_encrypted) === ''
            && trim((string) $evolution->analysis_encrypted) === ''
            && trim((string) $evolution->plan_encrypted) === '';
    }
}
