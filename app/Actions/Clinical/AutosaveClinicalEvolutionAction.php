<?php

declare(strict_types=1);

namespace App\Actions\Clinical;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Enums\DiagnosisConfirmationType;
use App\Enums\DiagnosisRole;
use App\Enums\DiagnosisSystem;
use App\Models\ClinicalDiagnosis;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalEvolution;
use App\Models\ClinicalProcedure;
use App\Models\User;
use App\Support\Clinical\VitalSignsCalculator;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

readonly class AutosaveClinicalEvolutionAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
        private VitalSignsCalculator $vitalsCalculator,
    ) {}

    /**
     * @param  array{
     *     payer_contract_id?: int|null,
     *     attention_purpose_code?: string,
     *     external_cause_code?: string,
     *     modality_code?: string,
     *     authorization_number?: string|null,
     *     siras_registration_number?: string|null,
     *     dispensing_amount?: string|int|float|null,
     *     chief_complaint?: string|null,
     *     subjective?: string|null,
     *     objective?: string|null,
     *     analysis?: string|null,
     *     plan?: string|null,
     *     personal_history?: string|null,
     *     active_medications?: string|null,
     *     vital_signs?: array<string, mixed>,
     *     prescriptions?: array<int, array{
     *         medication: string,
     *         dosage: string,
     *         frequency: string,
     *         duration: string,
     *         cum_code?: string|null,
     *         ium_code?: string|null,
     *         concentration?: string|null,
     *         pharmaceutical_form?: string|null,
     *         unit_measure?: string|null,
     *         quantity?: int|null,
     *         treatment_days?: int|null,
     *     }>,
     *     orders?: array<int, array{order_type: string, description: string, priority: string}>,
     *     diagnoses?: array<int, array{
     *         diagnosis_code_id?: int|null,
     *         diagnosis_role: string,
     *         confirmation_type: string,
     *         system: string,
     *         code: string,
     *         description: string,
     *     }>,
     *     procedures?: array<int, array{
     *         cups_procedure_id?: int|null,
     *         cups_code: string,
     *         description: string,
     *         service_group_code?: string,
     *         quantity?: int,
     *         unit_value?: string|null,
     *     }>,
     * }  $data
     */
    public function handle(
        ClinicalEncounter $encounter,
        array $data,
        User $actor,
        bool $recordAudit = false,
    ): ClinicalEncounter {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null || $encounter->tenant_id !== $tenantId) {
            throw new RuntimeException('No hay clínica activa válida para guardar la historia clínica.');
        }

        return DB::transaction(function () use ($encounter, $data, $actor, $tenantId, $recordAudit): ClinicalEncounter {
            $lockedEncounter = ClinicalEncounter::query()
                ->lockForUpdate()
                ->findOrFail($encounter->id);

            if ($lockedEncounter->isClosed()) {
                throw ValidationException::withMessages([
                    'encounter' => 'La atención clínica ya está cerrada y firmada; utilice una nota aclaratoria.',
                ]);
            }

            if (
                ! $lockedEncounter->encounter_type->allowsPrescriptions()
                && array_key_exists('prescriptions', $data)
                && $data['prescriptions'] !== []
            ) {
                throw ValidationException::withMessages([
                    'prescriptions' => 'La teleorientación en salud no permite prescripción de medicamentos (Res. 1644 de 2026).',
                ]);
            }

            $lockedEncounter->update([
                'payer_contract_id' => $data['payer_contract_id'] ?? $lockedEncounter->payer_contract_id,
                'attention_purpose_code' => $data['attention_purpose_code'] ?? $lockedEncounter->attention_purpose_code,
                'external_cause_code' => $data['external_cause_code'] ?? $lockedEncounter->external_cause_code,
                'modality_code' => $data['modality_code'] ?? $lockedEncounter->modality_code,
                'authorization_number' => array_key_exists('authorization_number', $data)
                    ? $this->nullableText($data['authorization_number'])
                    : $lockedEncounter->authorization_number,
                'siras_registration_number' => array_key_exists('siras_registration_number', $data)
                    ? $this->nullableText($data['siras_registration_number'])
                    : $lockedEncounter->siras_registration_number,
                'dispensing_amount' => array_key_exists('dispensing_amount', $data) && is_numeric($data['dispensing_amount'])
                    ? number_format((float) $data['dispensing_amount'], 2, '.', '')
                    : $lockedEncounter->dispensing_amount,
            ]);

            $evolution = ClinicalEvolution::query()
                ->where('encounter_id', $lockedEncounter->id)
                ->lockForUpdate()
                ->first();

            if (! $evolution instanceof ClinicalEvolution) {
                $evolution = ClinicalEvolution::query()->create([
                    'tenant_id' => $tenantId,
                    'encounter_id' => $lockedEncounter->id,
                    'is_locked' => false,
                ]);
            }

            $evolution->update([
                'chief_complaint_encrypted' => $this->nullableText($data['chief_complaint'] ?? null),
                'subjective_encrypted' => $this->nullableText($data['subjective'] ?? null),
                'objective_encrypted' => $this->nullableText($data['objective'] ?? null),
                'analysis_encrypted' => $this->nullableText($data['analysis'] ?? null),
                'plan_encrypted' => $this->nullableText($data['plan'] ?? null),
                'personal_history_encrypted' => $this->nullableText($data['personal_history'] ?? null),
                'active_medications_encrypted' => $this->nullableText($data['active_medications'] ?? null),
                'prescriptions_encrypted' => $data['prescriptions'] ?? ($evolution->prescriptions_encrypted ?? []),
                'orders_encrypted' => $data['orders'] ?? ($evolution->orders_encrypted ?? []),
                'vital_signs' => $this->vitalsCalculator->normalize($data['vital_signs'] ?? []),
                'last_autosaved_at' => now()->utc(),
            ]);

            if (array_key_exists('diagnoses', $data)) {
                ClinicalDiagnosis::query()
                    ->where('encounter_id', $lockedEncounter->id)
                    ->delete();

                foreach ($data['diagnoses'] as $diag) {
                    ClinicalDiagnosis::query()->create([
                        'tenant_id' => $tenantId,
                        'encounter_id' => $lockedEncounter->id,
                        'diagnosis_code_id' => $diag['diagnosis_code_id'] ?? null,
                        'diagnosis_role' => DiagnosisRole::from($diag['diagnosis_role']),
                        'confirmation_type' => DiagnosisConfirmationType::from($diag['confirmation_type']),
                        'system' => DiagnosisSystem::from($diag['system']),
                        'code' => strtoupper(trim($diag['code'])),
                        'description' => trim($diag['description']),
                    ]);
                }
            }

            if (array_key_exists('procedures', $data)) {
                ClinicalProcedure::query()
                    ->where('encounter_id', $lockedEncounter->id)
                    ->delete();

                foreach ($data['procedures'] as $proc) {
                    ClinicalProcedure::query()->create([
                        'tenant_id' => $tenantId,
                        'encounter_id' => $lockedEncounter->id,
                        'cups_procedure_id' => $proc['cups_procedure_id'] ?? null,
                        'cups_code' => strtoupper(trim($proc['cups_code'])),
                        'description' => trim($proc['description']),
                        'service_group_code' => $proc['service_group_code'] ?? '01',
                        'quantity' => max(1, (int) ($proc['quantity'] ?? 1)),
                        'unit_value' => $proc['unit_value'] ?? null,
                    ]);
                }
            }

            if ($recordAudit) {
                $this->auditLog->handle(
                    action: AuditAction::Update,
                    auditable: $lockedEncounter,
                    actor: $actor,
                    metadata: [
                        'encounter_uuid' => $lockedEncounter->uuid,
                        'encounter_number' => $lockedEncounter->encounter_number,
                    ],
                    tenantId: $tenantId,
                );
            }

            return $lockedEncounter->load(['patient', 'professional.user', 'evolution', 'diagnoses', 'procedures']);
        });
    }

    private function nullableText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
