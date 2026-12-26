<?php

declare(strict_types=1);

use App\Actions\Audit\RecordAuditLogAction;
use App\Actions\Clinical\AutosaveClinicalEvolutionAction;
use App\Actions\Clinical\CloseClinicalEncounterAction;
use App\Actions\Clinical\CreateClinicalAddendumAction;
use App\Actions\Clinical\SignInformedConsentAction;
use App\Enums\AuditAction;
use App\Enums\DiagnosisConfirmationType;
use App\Enums\DiagnosisRole;
use App\Models\ClinicalEncounter;
use App\Models\CupsProcedure;
use App\Models\DiagnosisCode;
use App\Models\MedicationCode;
use App\Models\PayerContract;
use App\Models\PayerContractTariff;
use App\Models\User;
use App\Support\Clinical\VitalSignsCalculator;
use App\Support\Rips\RipsReference;
use App\Support\Tenancy\TenantContext;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Title('Atención Clínica (HCE)')] class extends Component
{
    public ClinicalEncounter $encounter;

    public string $chief_complaint = '';

    public string $subjective = '';

    public string $objective = '';

    public string $analysis = '';

    public string $plan = '';

    public string $personal_history = '';

    public string $active_medications = '';

    public string $systolic_bp = '';

    public string $diastolic_bp = '';

    public string $heart_rate = '';

    public string $respiratory_rate = '';

    public string $temperature_c = '';

    public string $spo2 = '';

    public string $weight_kg = '';

    public string $height_cm = '';

    public string $attention_purpose_code = '16';

    public string $external_cause_code = '38';

    public string $user_type_code = '';

    public bool $disability_issued = false;

    public string $modality_code = '01';

    public string $authorization_number = '';

    public string $siras_registration_number = '';

    public string $payer_contract_id = '';

    public string $diagnosisQuery = '';

    public string $procedureQuery = '';

    public string $medicationQuery = '';

    /**
     * @var array<int, array{
     *     diagnosis_code_id: int|null,
     *     diagnosis_role: string,
     *     confirmation_type: string,
     *     system: string,
     *     code: string,
     *     description: string,
     * }>
     */
    public array $diagnoses = [];

    /**
     * @var array<int, array{
     *     cups_procedure_id: int|null,
     *     cups_code: string,
     *     description: string,
     *     service_group_code: string|null,
     *     service_code: string|null,
     *     quantity: int,
     *     unit_value: string|null,
     * }>
     */
    public array $procedures = [];

    /**
     * @var array<int, array{
     *     medication: string,
     *     dosage: string,
     *     frequency: string,
     *     duration: string,
     *     cum_code?: string|null,
     *     ium_code?: string|null,
     *     concentration?: string|null,
     *     pharmaceutical_form?: string|null,
     *     unit_measure?: string|null,
     *     quantity?: int|null,
     *     treatment_days?: int|null,
     *     unit_value?: string|null,
     *     dispense_unit_code?: int|null,
     * }>
     */
    public array $prescriptions = [];

    /**
     * @var array<int, array{order_type: string, description: string, priority: string}>
     */
    public array $orders = [];

    public string $newMedication = '';

    public string $newCumCode = '';

    public string $newIumCode = '';

    public string $newConcentration = '';

    public string $newPharmaceuticalForm = '';

    public string $newUnitMeasure = '';

    public int $newQuantity = 1;

    public int $newTreatmentDays = 30;

    public string $newUnitValue = '';

    public string $newDispenseUnit = '';

    public string $newDosage = '';

    public string $newFrequency = '';

    public string $newDuration = '';

    public string $newOrderType = 'Laboratorio';

    public string $newOrderDescription = '';

    public string $newOrderPriority = 'Rutina';

    public bool $showAddendumForm = false;

    public string $addendumReason = '';

    public string $addendumText = '';

    public bool $showConsentForm = false;

    public string $consentProcedureName = 'Atención clínica ambulatoria y procedimientos diagnósticos';

    public string $consentContent = 'Declaro haber recibido información clara sobre el procedimiento, riesgos, beneficios y alternativas.';

    public string $consentSignerName = '';

    public bool $consentAccepted = false;

    public string $lastAutosavedLabel = 'Sin autoguardado aún';

    public string $draftSavedMessage = '';

    public function mount(RecordAuditLogAction $auditLog, TenantContext $tenantContext): void
    {
        if ($this->encounter->tenant_id !== $tenantContext->id()) {
            abort(404);
        }

        $this->authorize('view', $this->encounter);

        $this->encounter->load([
            'patient',
            'professional.user',
            'payerContract',
            'evolution',
            'diagnoses',
            'procedures',
            'addenda.author',
            'informedConsents',
        ]);

        $patient = $this->encounter->patient;
        $this->consentSignerName = $patient !== null ? $patient->full_name_encrypted : '';

        $user = Auth::user();

        if ($user instanceof User) {
            $auditLog->handle(
                action: AuditAction::View,
                auditable: $this->encounter,
                actor: $user,
                metadata: [
                    'encounter_uuid' => $this->encounter->uuid,
                    'encounter_number' => $this->encounter->encounter_number,
                ],
                tenantId: $this->encounter->tenant_id,
            );
        }

        $this->hydrateFromEncounter();
    }

    public function addDiagnosis(int $diagnosisCodeId, AutosaveClinicalEvolutionAction $autosave): void
    {
        $this->authorize('update', $this->encounter);

        $catalog = DiagnosisCode::query()->active()->findOrFail($diagnosisCodeId);

        $role = $this->nextDiagnosisRole();

        $this->diagnoses[] = [
            'diagnosis_code_id' => $catalog->id,
            'diagnosis_role' => $role->value,
            'confirmation_type' => DiagnosisConfirmationType::ImpresionDiagnostica->value,
            'system' => $catalog->system->value,
            'code' => $catalog->code,
            'description' => $catalog->description,
        ];

        $this->diagnosisQuery = '';
        $this->autosave($autosave);
    }

    public function updateDiagnosisMeta(int $index, string $field, string $value, AutosaveClinicalEvolutionAction $autosave): void
    {
        $this->authorize('update', $this->encounter);

        if (! isset($this->diagnoses[$index])) {
            return;
        }

        if ($field === 'diagnosis_role' && DiagnosisRole::tryFrom($value) !== null) {
            $this->diagnoses[$index]['diagnosis_role'] = $value;
            $this->autosave($autosave);
        } elseif ($field === 'confirmation_type' && DiagnosisConfirmationType::tryFrom($value) !== null) {
            $this->diagnoses[$index]['confirmation_type'] = $value;
            $this->autosave($autosave);
        }
    }

    public function removeDiagnosis(int $index, AutosaveClinicalEvolutionAction $autosave): void
    {
        $this->authorize('update', $this->encounter);

        if (isset($this->diagnoses[$index])) {
            array_splice($this->diagnoses, $index, 1);
            $this->autosave($autosave);
        }
    }

    public function addProcedure(int $cupsProcedureId, AutosaveClinicalEvolutionAction $autosave): void
    {
        $this->authorize('update', $this->encounter);

        $catalog = CupsProcedure::query()->active()->findOrFail($cupsProcedureId);

        $unitValue = null;

        if ($this->payer_contract_id !== '') {
            $tariff = PayerContractTariff::query()
                ->where('payer_contract_id', (int) $this->payer_contract_id)
                ->where('cups_code', $catalog->code)
                ->where('is_active', true)
                ->first();

            if ($tariff instanceof PayerContractTariff) {
                $unitValue = $tariff->unit_value;
            }
        }

        $this->procedures[] = [
            'cups_procedure_id' => $catalog->id,
            'cups_code' => $catalog->code,
            'description' => $catalog->description,
            'service_group_code' => $catalog->group_code,
            'service_code' => $catalog->service_code,
            'quantity' => 1,
            'unit_value' => $unitValue,
        ];

        $this->procedureQuery = '';
        $this->autosave($autosave);
    }

    /**
     * Al cambiar de pagador, los valores que venían de la tarifa anterior se reemplazan; los escritos a mano se conservan.
     */
    public function updatedPayerContractId(string $value): void
    {
        $this->authorize('update', $this->encounter);

        $previous = $this->encounter->payer_contract_id !== null ? $this->tariffs($this->encounter->payer_contract_id) : [];
        $current = $value !== '' ? $this->tariffs((int) $value) : [];

        foreach ($this->procedures as $idx => $proc) {
            $code = $proc['cups_code'];
            $unitValue = (string) ($proc['unit_value'] ?? '');
            $fromPrevious = isset($previous[$code]) && $unitValue !== '' && (float) $unitValue === (float) $previous[$code];

            if ($unitValue === '' || $fromPrevious) {
                $this->procedures[$idx]['unit_value'] = $current[$code] ?? null;
            }
        }

        $this->autosave(app(AutosaveClinicalEvolutionAction::class));
    }

    /**
     * @return array<string, string>
     */
    private function tariffs(int $contractId): array
    {
        return PayerContractTariff::query()
            ->where('payer_contract_id', $contractId)
            ->where('is_active', true)
            ->get(['cups_code', 'unit_value'])
            ->mapWithKeys(static fn (PayerContractTariff $tariff): array => [$tariff->cups_code => $tariff->unit_value])
            ->all();
    }

    public function updateProcedureMeta(int $index, string $field, string $value, AutosaveClinicalEvolutionAction $autosave): void
    {
        $this->authorize('update', $this->encounter);

        if (! isset($this->procedures[$index])) {
            return;
        }

        if ($field === 'quantity') {
            $this->procedures[$index]['quantity'] = max(1, (int) $value);
            $this->autosave($autosave);
        } elseif ($field === 'unit_value') {
            $trimmed = trim($value);
            $this->procedures[$index]['unit_value'] = $trimmed !== '' && is_numeric($trimmed)
                ? number_format(max(0, (float) $trimmed), 2, '.', '')
                : null;
            $this->autosave($autosave);
        } elseif ($field === 'service_code' && ($value === '' || RipsReference::has('services', (int) $value))) {
            $this->procedures[$index]['service_code'] = $value !== '' ? $value : null;
            $this->autosave($autosave);
        }
    }

    public function removeProcedure(int $index, AutosaveClinicalEvolutionAction $autosave): void
    {
        $this->authorize('update', $this->encounter);

        if (isset($this->procedures[$index])) {
            array_splice($this->procedures, $index, 1);
            $this->autosave($autosave);
        }
    }

    public function selectMedication(int $medicationCodeId): void
    {
        $this->authorize('update', $this->encounter);

        $med = MedicationCode::query()->active()->findOrFail($medicationCodeId);
        // Se prescribe por denominación común (DCI); la marca solo ayuda a elegir la presentación.
        $this->newMedication = mb_substr(trim($med->dci_name.($med->concentration ? ' '.$med->concentration : '')), 0, 160);
        $this->newCumCode = $med->cum_code;
        $this->newIumCode = $med->ium_code ?? '';
        $this->newConcentration = $med->concentration ?? '';
        $this->newPharmaceuticalForm = $med->pharmaceutical_form ?? '';
        $this->newUnitMeasure = $med->unit_measure ?? '';
        $dispenseUnit = RipsReference::dispenseUnit($med->unit_measure);
        $this->newDispenseUnit = $dispenseUnit !== null ? (string) $dispenseUnit : '';
        $this->medicationQuery = '';
    }

    public function addPrescription(AutosaveClinicalEvolutionAction $autosave): void
    {
        $this->authorize('update', $this->encounter);

        if (! $this->encounter->encounter_type->allowsPrescriptions()) {
            $this->addError('prescriptions', 'La modalidad Teleorientación no permite prescripción de medicamentos (Res. 1644/2026).');

            return;
        }

        $validated = $this->validate([
            'newMedication' => ['required', 'string', 'max:160'],
            'newDosage' => ['required', 'string', 'max:80'],
            'newFrequency' => ['required', 'string', 'max:80'],
            'newDuration' => ['required', 'string', 'max:80'],
            'newQuantity' => ['integer', 'min:1', 'max:999'],
            'newTreatmentDays' => ['integer', 'min:1', 'max:365'],
            'newUnitValue' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'newDispenseUnit' => ['nullable', Rule::in(array_keys(RipsReference::table('dispense_units')))],
        ]);

        $entry = [
            'medication' => trim($validated['newMedication']),
            'dosage' => trim($validated['newDosage']),
            'frequency' => trim($validated['newFrequency']),
            'duration' => trim($validated['newDuration']),
            'quantity' => (int) $validated['newQuantity'],
            'treatment_days' => (int) $validated['newTreatmentDays'],
        ];

        if (trim($this->newCumCode) !== '') {
            $entry['cum_code'] = strtoupper(trim($this->newCumCode));
        }

        if (trim($this->newIumCode) !== '') {
            $entry['ium_code'] = strtoupper(trim($this->newIumCode));
        }

        if (trim($this->newConcentration) !== '') {
            $entry['concentration'] = trim($this->newConcentration);
        }

        if (trim($this->newPharmaceuticalForm) !== '') {
            $entry['pharmaceutical_form'] = trim($this->newPharmaceuticalForm);
        }

        if (trim($this->newUnitMeasure) !== '') {
            $entry['unit_measure'] = strtoupper(trim($this->newUnitMeasure));
        }

        if ((float) $validated['newUnitValue'] > 0.0) {
            $entry['unit_value'] = number_format((float) $validated['newUnitValue'], 2, '.', '');
        }

        if ($validated['newDispenseUnit'] !== '' && $validated['newDispenseUnit'] !== null) {
            $entry['dispense_unit_code'] = (int) $validated['newDispenseUnit'];
        }

        $this->prescriptions[] = $entry;

        $this->reset([
            'newMedication',
            'newCumCode',
            'newIumCode',
            'newConcentration',
            'newPharmaceuticalForm',
            'newUnitMeasure',
            'newDosage',
            'newFrequency',
            'newDuration',
            'newUnitValue',
            'newDispenseUnit',
            'medicationQuery',
        ]);
        $this->newQuantity = 1;
        $this->newTreatmentDays = 30;
        $this->autosave($autosave);
    }

    public function repeatPreviousPrescriptions(AutosaveClinicalEvolutionAction $autosave): void
    {
        $this->authorize('update', $this->encounter);

        if (! $this->encounter->encounter_type->allowsPrescriptions()) {
            $this->addError('prescriptions', 'La modalidad Teleorientación no permite prescripción de medicamentos (Res. 1644/2026).');

            return;
        }

        $previous = $this->previousEncounter();
        $previousEvolution = $previous?->evolution;
        $priorRx = $previousEvolution !== null ? ($previousEvolution->prescriptions_encrypted ?? []) : [];

        if ($priorRx === []) {
            Flux::toast(variant: 'warning', text: 'La atención previa no contiene medicamentos formulados.');

            return;
        }

        // Repetir la fórmula no implica que la clínica haya dispensado de nuevo.
        $this->prescriptions = array_values(array_map(
            static fn (array $rx): array => [...$rx, 'unit_value' => null],
            $priorRx,
        ));

        $this->autosave($autosave);

        Flux::toast(variant: 'success', text: 'Fórmula previa copiada en 1 clic. Revise dosis antes de firmar.');
    }

    public function removePrescription(int $index, AutosaveClinicalEvolutionAction $autosave): void
    {
        $this->authorize('update', $this->encounter);

        if (isset($this->prescriptions[$index])) {
            array_splice($this->prescriptions, $index, 1);
            $this->autosave($autosave);
        }
    }

    public function addOrder(AutosaveClinicalEvolutionAction $autosave): void
    {
        $this->authorize('update', $this->encounter);

        $validated = $this->validate([
            'newOrderType' => ['required', 'string', 'max:60'],
            'newOrderDescription' => ['required', 'string', 'max:250'],
            'newOrderPriority' => ['required', 'string', 'max:40'],
        ]);

        $this->orders[] = [
            'order_type' => trim($validated['newOrderType']),
            'description' => trim($validated['newOrderDescription']),
            'priority' => trim($validated['newOrderPriority']),
        ];

        $this->newOrderDescription = '';
        $this->autosave($autosave);
    }

    public function removeOrder(int $index, AutosaveClinicalEvolutionAction $autosave): void
    {
        $this->authorize('update', $this->encounter);

        if (isset($this->orders[$index])) {
            array_splice($this->orders, $index, 1);
            $this->autosave($autosave);
        }
    }

    public function autosave(AutosaveClinicalEvolutionAction $action): void
    {
        if ($this->encounter->isClosed()) {
            return;
        }

        $user = Auth::user();

        if (! $user instanceof User || $user->cannot('update', $this->encounter)) {
            return;
        }

        $this->persistEvolution($action, $user, recordAudit: false);
    }

    public function saveManual(AutosaveClinicalEvolutionAction $action): void
    {
        $this->authorize('update', $this->encounter);
        $this->resetValidation();

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $this->persistEvolution($action, $user, recordAudit: true);
        $this->draftSavedMessage = 'Borrador clínico guardado y cifrado a las '.now()->setTimezone($this->displayTimezone())->format('H:i:s').'.';

        Flux::toast(variant: 'success', text: 'Evolución clínica guardada en borrador cifrado.');
    }

    public function closeAndSign(
        AutosaveClinicalEvolutionAction $autosave,
        CloseClinicalEncounterAction $closeAction,
    ): void {
        $this->authorize('sign', $this->encounter);
        $this->resetValidation();
        $this->draftSavedMessage = '';

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $this->persistEvolution($autosave, $user, recordAudit: false);
        $this->encounter = $closeAction->handle($this->encounter, $user);

        Flux::toast(variant: 'success', text: 'Atención firmada y cerrada de forma inmutable (Res. 1995/1999).');
    }

    public function submitAddendum(CreateClinicalAddendumAction $addendumAction): void
    {
        $this->authorize('addAddendum', $this->encounter);

        $validated = $this->validate([
            'addendumReason' => ['required', 'string', 'max:255'],
            'addendumText' => ['required', 'string', 'max:3000'],
        ]);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $addendumAction->handle($this->encounter, [
            'reason' => $validated['addendumReason'],
            'addendum_text' => $validated['addendumText'],
        ], $user);

        $this->encounter->load(['addenda.author']);
        $this->reset(['showAddendumForm', 'addendumReason', 'addendumText']);

        Flux::toast(variant: 'success', text: 'Nota aclaratoria anexada al registro clínico.');
    }

    public function signConsent(SignInformedConsentAction $consentAction): void
    {
        $this->authorize('signConsent', $this->encounter);

        $validated = $this->validate([
            'consentProcedureName' => ['required', 'string', 'max:255'],
            'consentContent' => ['required', 'string', 'max:4000'],
            'consentSignerName' => ['required', 'string', 'max:160'],
            'consentAccepted' => ['accepted'],
        ], [
            'consentAccepted.accepted' => 'Debe confirmar la aceptación expresa del paciente.',
        ]);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $consentAction->handle($this->encounter, [
            'procedure_name' => $validated['consentProcedureName'],
            'consent_content' => $validated['consentContent'],
            'signer_name' => $validated['consentSignerName'],
            'accepted_by_patient' => true,
        ], $user);

        $this->encounter->load(['informedConsents']);
        $this->showConsentForm = false;
        $this->consentAccepted = false;

        Flux::toast(variant: 'success', text: 'Consentimiento informado cifrado y archivado.');
    }

    /**
     * @return array{bmi: float|null, category: string}
     */
    #[Computed]
    public function bmiPreview(): array
    {
        $calculator = app(VitalSignsCalculator::class);
        $weight = is_numeric($this->weight_kg) ? (float) $this->weight_kg : null;
        $height = is_numeric($this->height_cm) ? (float) $this->height_cm : null;
        $bmi = $calculator->computeBmi($weight, $height);

        return [
            'bmi' => $bmi,
            'category' => $calculator->classifyBmi($bmi),
        ];
    }

    #[Computed]
    public function previousEncounter(): ?ClinicalEncounter
    {
        return ClinicalEncounter::query()
            ->with(['professional.user', 'diagnoses', 'evolution'])
            ->where('patient_id', $this->encounter->patient_id)
            ->whereKeyNot($this->encounter->id)
            ->latest('opened_at')
            ->first();
    }

    /**
     * @return Collection<int, DiagnosisCode>
     */
    #[Computed]
    public function matchingDiagnoses(): Collection
    {
        $query = trim($this->diagnosisQuery);

        if (mb_strlen($query) < 2) {
            return new Collection;
        }

        return DiagnosisCode::query()
            ->active()
            ->search($query)
            ->limit(6)
            ->get();
    }

    /**
     * @return Collection<int, CupsProcedure>
     */
    #[Computed]
    public function matchingProcedures(): Collection
    {
        $query = trim($this->procedureQuery);

        if (mb_strlen($query) < 2) {
            return new Collection;
        }

        return CupsProcedure::query()
            ->active()
            ->search($query)
            ->limit(6)
            ->get();
    }

    /**
     * @return Collection<int, MedicationCode>
     */
    #[Computed]
    public function matchingMedications(): Collection
    {
        $query = trim($this->medicationQuery);

        if (mb_strlen($query) < 2) {
            return new Collection;
        }

        return MedicationCode::query()
            ->active()
            ->search($query)
            ->orderBy('dci_name')
            ->limit(12)
            ->get();
    }

    /**
     * @return Collection<int, PayerContract>
     */
    #[Computed]
    public function activeContracts(): Collection
    {
        return PayerContract::query()
            ->activeOn()
            ->orderBy('payer_name')
            ->get();
    }

    /**
     * @return array<int|string, string>
     */
    public function servicesForGroup(?string $group): array
    {
        $services = array_filter(
            RipsReference::table('services'),
            static fn (mixed $service): bool => is_array($service) && $service['group'] === $group,
        );

        return array_map(static fn (array $service): string => (string) $service['name'], $services);
    }

    public function displayTimezone(): string
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null
            ? $tenant->timezone
            : (string) config('clinica.display_timezone', 'America/Bogota');
    }

    private function persistEvolution(
        AutosaveClinicalEvolutionAction $action,
        User $actor,
        bool $recordAudit,
    ): void {
        $this->encounter = $action->handle(
            encounter: $this->encounter,
            data: [
                'payer_contract_id' => $this->payer_contract_id !== '' ? (int) $this->payer_contract_id : null,
                'attention_purpose_code' => $this->attention_purpose_code,
                'external_cause_code' => $this->external_cause_code,
                'modality_code' => $this->modality_code,
                'authorization_number' => $this->authorization_number,
                'siras_registration_number' => $this->siras_registration_number,
                'user_type_code' => $this->user_type_code,
                'disability_issued' => $this->disability_issued,
                'chief_complaint' => $this->chief_complaint,
                'subjective' => $this->subjective,
                'objective' => $this->objective,
                'analysis' => $this->analysis,
                'plan' => $this->plan,
                'personal_history' => $this->personal_history,
                'active_medications' => $this->active_medications,
                'vital_signs' => [
                    'systolic_bp' => $this->systolic_bp,
                    'diastolic_bp' => $this->diastolic_bp,
                    'heart_rate' => $this->heart_rate,
                    'respiratory_rate' => $this->respiratory_rate,
                    'temperature_c' => $this->temperature_c,
                    'spo2' => $this->spo2,
                    'weight_kg' => $this->weight_kg,
                    'height_cm' => $this->height_cm,
                ],
                'prescriptions' => $this->prescriptions,
                'orders' => $this->orders,
                'diagnoses' => $this->diagnoses,
                'procedures' => $this->procedures,
            ],
            actor: $actor,
            recordAudit: $recordAudit,
        );

        $savedAt = $this->encounter->evolution?->last_autosaved_at;

        if ($savedAt !== null) {
            $this->lastAutosavedLabel = 'Autoguardado '.$savedAt->setTimezone($this->displayTimezone())->format('H:i:s');
        }
    }

    private function hydrateFromEncounter(): void
    {
        $evolution = $this->encounter->evolution;
        $vitals = $evolution !== null ? ($evolution->vital_signs ?? []) : [];

        $this->payer_contract_id = $this->encounter->payer_contract_id !== null
            ? (string) $this->encounter->payer_contract_id
            : '';
        $this->attention_purpose_code = $this->encounter->attention_purpose_code;
        $this->external_cause_code = $this->encounter->external_cause_code;
        $this->modality_code = $this->encounter->modality_code;
        $this->authorization_number = $this->encounter->authorization_number ?? '';
        $this->siras_registration_number = $this->encounter->siras_registration_number ?? '';
        $this->user_type_code = $this->encounter->user_type_code ?? '';
        $this->disability_issued = $this->encounter->disability_issued;

        $this->chief_complaint = $evolution !== null ? ($evolution->chief_complaint_encrypted ?? '') : '';
        $this->subjective = $evolution !== null ? ($evolution->subjective_encrypted ?? '') : '';
        $this->objective = $evolution !== null ? ($evolution->objective_encrypted ?? '') : '';
        $this->analysis = $evolution !== null ? ($evolution->analysis_encrypted ?? '') : '';
        $this->plan = $evolution !== null ? ($evolution->plan_encrypted ?? '') : '';
        $this->personal_history = $evolution !== null ? ($evolution->personal_history_encrypted ?? '') : '';
        $this->active_medications = $evolution !== null ? ($evolution->active_medications_encrypted ?? '') : '';

        $this->systolic_bp = isset($vitals['systolic_bp']) ? (string) $vitals['systolic_bp'] : '';
        $this->diastolic_bp = isset($vitals['diastolic_bp']) ? (string) $vitals['diastolic_bp'] : '';
        $this->heart_rate = isset($vitals['heart_rate']) ? (string) $vitals['heart_rate'] : '';
        $this->respiratory_rate = isset($vitals['respiratory_rate']) ? (string) $vitals['respiratory_rate'] : '';
        $this->temperature_c = isset($vitals['temperature_c']) ? (string) $vitals['temperature_c'] : '';
        $this->spo2 = isset($vitals['spo2']) ? (string) $vitals['spo2'] : '';
        $this->weight_kg = isset($vitals['weight_kg']) ? (string) $vitals['weight_kg'] : '';
        $this->height_cm = isset($vitals['height_cm']) ? (string) $vitals['height_cm'] : '';

        $this->prescriptions = $evolution !== null ? ($evolution->prescriptions_encrypted ?? []) : [];
        $this->orders = $evolution !== null ? ($evolution->orders_encrypted ?? []) : [];

        $this->diagnoses = $this->encounter->diagnoses
            ->map(static fn ($diag): array => [
                'diagnosis_code_id' => $diag->diagnosis_code_id,
                'diagnosis_role' => $diag->diagnosis_role->value,
                'confirmation_type' => $diag->confirmation_type->value,
                'system' => $diag->system->value,
                'code' => $diag->code,
                'description' => $diag->description,
            ])
            ->values()
            ->all();

        $this->procedures = $this->encounter->procedures
            ->map(static fn ($proc): array => [
                'cups_procedure_id' => $proc->cups_procedure_id,
                'cups_code' => $proc->cups_code,
                'description' => $proc->description,
                'service_group_code' => $proc->service_group_code,
                'service_code' => $proc->service_code,
                'quantity' => $proc->quantity,
                'unit_value' => $proc->unit_value,
            ])
            ->values()
            ->all();

        if ($evolution?->last_autosaved_at !== null) {
            $this->lastAutosavedLabel = 'Autoguardado '.$evolution->last_autosaved_at->setTimezone($this->displayTimezone())->format('H:i:s');
        }
    }

    private function nextDiagnosisRole(): DiagnosisRole
    {
        $usedRoles = array_column($this->diagnoses, 'diagnosis_role');

        foreach ([
            DiagnosisRole::Principal,
            DiagnosisRole::Relacionado1,
            DiagnosisRole::Relacionado2,
            DiagnosisRole::Relacionado3,
            DiagnosisRole::Complicacion,
        ] as $candidate) {
            if (! in_array($candidate->value, $usedRoles, true)) {
                return $candidate;
            }
        }

        return DiagnosisRole::Relacionado3;
    }
};
