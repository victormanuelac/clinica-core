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
use App\Models\PayerContract;
use App\Models\User;
use App\Support\Clinical\VitalSignsCalculator;
use App\Support\Rips\RipsReference;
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
     *     user_type_code?: string|null,
     *     disability_issued?: bool,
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
     *         unit_value?: string|int|float|null,
     *         dispense_unit_code?: int|null,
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
     *         service_group_code?: string|null,
     *         service_code?: string|null,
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

            $this->assertOfficialCodes($data);

            $lockedEncounter->update([
                'payer_contract_id' => array_key_exists('payer_contract_id', $data)
                    ? $this->payerContractId($data['payer_contract_id'])
                    : $lockedEncounter->payer_contract_id,
                'attention_purpose_code' => $data['attention_purpose_code'] ?? $lockedEncounter->attention_purpose_code,
                'external_cause_code' => $data['external_cause_code'] ?? $lockedEncounter->external_cause_code,
                'user_type_code' => array_key_exists('user_type_code', $data)
                    ? $this->nullableText($data['user_type_code'])
                    : $lockedEncounter->user_type_code,
                'disability_issued' => $data['disability_issued'] ?? $lockedEncounter->disability_issued,
                'modality_code' => $data['modality_code'] ?? $lockedEncounter->modality_code,
                'authorization_number' => array_key_exists('authorization_number', $data)
                    ? $this->nullableText($data['authorization_number'])
                    : $lockedEncounter->authorization_number,
                'siras_registration_number' => array_key_exists('siras_registration_number', $data)
                    ? $this->nullableText($data['siras_registration_number'])
                    : $lockedEncounter->siras_registration_number,
                'dispensing_amount' => $this->dispensingAmount($lockedEncounter, $data),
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
                        'service_code' => $this->nullableText($proc['service_code'] ?? null),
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

    /**
     * Nulo significa atención particular. El alcance por clínica impide asociar un contrato ajeno.
     */
    private function payerContractId(?int $contractId): ?int
    {
        if ($contractId !== null && ! PayerContract::query()->whereKey($contractId)->exists()) {
            throw ValidationException::withMessages(['payer_contract_id' => 'El contrato seleccionado no existe en esta clínica.']);
        }

        return $contractId;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertOfficialCodes(array $data): void
    {
        $tables = [
            'attention_purpose_code' => ['purposes', 'La finalidad no existe en la tabla oficial SISPRO.'],
            'external_cause_code' => ['external_causes', 'La causa que motiva la atención no existe en la tabla oficial SISPRO.'],
            'modality_code' => ['modalities', 'La modalidad de atención no existe en la tabla oficial SISPRO.'],
            'user_type_code' => ['user_types', 'El tipo de usuario no existe en la tabla oficial SISPRO.'],
        ];

        foreach ($tables as $field => [$table, $message]) {
            $code = $data[$field] ?? null;

            if ($code !== null && $code !== '' && ! RipsReference::has($table, (string) $code)) {
                throw ValidationException::withMessages([$field => $message]);
            }
        }
    }

    /**
     * El valor dispensado sale de la fórmula: cantidad por valor unitario de cada medicamento entregado.
     *
     * @param  array<string, mixed>  $data
     */
    private function dispensingAmount(ClinicalEncounter $encounter, array $data): string
    {
        $value = static fn (array $rx): float => is_numeric($rx['unit_value'] ?? null)
            ? (float) $rx['unit_value'] * max(1, (int) ($rx['quantity'] ?? 1))
            : 0.0;
        /** @var array<int, array<string, mixed>>|null $prescriptions */
        $prescriptions = $data['prescriptions'] ?? null;
        $total = array_sum(array_map($value, $prescriptions ?? []));

        if ($total > 0.0) {
            return number_format($total, 2, '.', '');
        }

        if (is_numeric($data['dispensing_amount'] ?? null)) {
            return number_format((float) $data['dispensing_amount'], 2, '.', '');
        }

        $previouslyPriced = array_sum(array_map($value, $encounter->evolution->prescriptions_encrypted ?? [])) > 0.0;

        return $prescriptions !== null && ($prescriptions === [] || $previouslyPriced) ? '0.00' : $encounter->dispensing_amount;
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
