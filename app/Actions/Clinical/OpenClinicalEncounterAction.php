<?php

declare(strict_types=1);

namespace App\Actions\Clinical;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AppointmentStatus;
use App\Enums\AuditAction;
use App\Enums\EncounterStatus;
use App\Enums\EncounterType;
use App\Models\Appointment;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalEvolution;
use App\Models\Patient;
use App\Models\PayerContract;
use App\Models\Professional;
use App\Models\User;
use App\Support\Clinical\VitalSignsCalculator;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

readonly class OpenClinicalEncounterAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
        private VitalSignsCalculator $vitalsCalculator,
    ) {}

    /**
     * @param  array{
     *     appointment_id?: int|null,
     *     patient_id?: int|null,
     *     professional_id?: int|null,
     *     payer_contract_id?: int|null,
     *     encounter_type?: string|EncounterType,
     *     location_unit?: string|null,
     * }  $data
     */
    public function handle(array $data, User $actor): ClinicalEncounter
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null) {
            throw new RuntimeException('No hay clínica activa en contexto para abrir una atención clínica.');
        }

        return DB::transaction(function () use ($data, $actor, $tenantId): ClinicalEncounter {
            $appointment = null;

            if (($data['appointment_id'] ?? null) !== null) {
                $appointment = Appointment::query()
                    ->lockForUpdate()
                    ->findOrFail((int) $data['appointment_id']);

                if ($appointment->status === AppointmentStatus::Cancelled) {
                    throw ValidationException::withMessages([
                        'appointment_id' => 'No es posible abrir historia clínica sobre una cita cancelada.',
                    ]);
                }

                $existingEncounter = ClinicalEncounter::query()
                    ->where('appointment_id', $appointment->id)
                    ->first();

                if ($existingEncounter instanceof ClinicalEncounter) {
                    return $existingEncounter->load(['patient', 'professional.user', 'evolution', 'diagnoses', 'procedures']);
                }
            }

            $patientId = $appointment instanceof Appointment ? $appointment->patient_id : ($data['patient_id'] ?? null);
            $professionalId = $appointment instanceof Appointment ? $appointment->professional_id : ($data['professional_id'] ?? null);

            if ($patientId === null || $professionalId === null) {
                throw ValidationException::withMessages([
                    'patient_id' => 'Se requiere paciente y profesional para iniciar la atención clínica.',
                ]);
            }

            $patient = Patient::query()->findOrFail((int) $patientId);
            $professional = Professional::query()->active()->findOrFail((int) $professionalId);

            $encounterType = $data['encounter_type'] ?? EncounterType::Outpatient;
            $resolvedType = $encounterType instanceof EncounterType
                ? $encounterType
                : EncounterType::from($encounterType);

            $payerContractId = $data['payer_contract_id'] ?? null;

            if ($payerContractId === null && is_string($patient->eps_code) && $patient->eps_code !== '') {
                $matchingContract = PayerContract::query()
                    ->activeOn()
                    ->where('payer_code_eps', $patient->eps_code)
                    ->orderByDesc('valid_from')
                    ->first();

                $payerContractId = $matchingContract?->id;
            }

            $sequenceCount = ClinicalEncounter::query()
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->count() + 1;

            $encounterNumber = sprintf('HCE-%s-%05d', now()->format('Y'), $sequenceCount);

            $encounter = ClinicalEncounter::query()->create([
                'tenant_id' => $tenantId,
                'encounter_number' => $encounterNumber,
                'patient_id' => $patient->id,
                'professional_id' => $professional->id,
                'appointment_id' => $appointment?->id,
                'payer_contract_id' => $payerContractId,
                'encounter_type' => $resolvedType,
                'location_unit' => $data['location_unit'] ?? $appointment?->consulting_room,
                'attention_purpose_code' => '16',
                'external_cause_code' => '38',
                'modality_code' => $resolvedType->defaultRipsModality(),
                'status' => EncounterStatus::Open,
                'opened_at' => now()->utc(),
            ]);

            $previousEvolution = ClinicalEvolution::query()
                ->whereHas('encounter', static function ($query) use ($patient, $encounter): void {
                    $query->where('patient_id', $patient->id)
                        ->whereKeyNot($encounter->id);
                })
                ->latest('id')
                ->first();

            ClinicalEvolution::query()->create([
                'tenant_id' => $tenantId,
                'encounter_id' => $encounter->id,
                'personal_history_encrypted' => $previousEvolution?->personal_history_encrypted,
                'active_medications_encrypted' => $previousEvolution?->active_medications_encrypted,
                'prescriptions_encrypted' => [],
                'orders_encrypted' => [],
                'vital_signs' => $this->vitalsCalculator->normalize([]),
                'is_locked' => false,
                'last_autosaved_at' => now()->utc(),
            ]);

            if ($appointment instanceof Appointment && in_array($appointment->status, [
                AppointmentStatus::Scheduled,
                AppointmentStatus::Confirmed,
                AppointmentStatus::Arrived,
            ], true)) {
                $appointment->update(['status' => AppointmentStatus::InProgress]);
            }

            $this->auditLog->handle(
                action: AuditAction::Create,
                auditable: $encounter,
                actor: $actor,
                metadata: [
                    'encounter_uuid' => $encounter->uuid,
                    'encounter_number' => $encounter->encounter_number,
                    'patient_uuid' => $patient->uuid,
                ],
                tenantId: $tenantId,
            );

            return $encounter->load(['patient', 'professional.user', 'evolution', 'diagnoses', 'procedures']);
        });
    }
}
