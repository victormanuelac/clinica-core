<?php

declare(strict_types=1);

namespace App\Services\Rips;

use App\Enums\DiagnosisRole;
use App\Enums\DiagnosisSystem;
use App\Enums\EncounterType;
use App\Enums\RipsOperationType;
use App\Models\ClinicalDiagnosis;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalProcedure;
use App\Models\HealthInvoice;
use App\Models\Professional;
use App\Models\Tenant;
use App\Support\Rips\RipsReference;
use Illuminate\Support\Collection;

readonly class Rips2026JsonSerializer
{
    public function __construct(
        private RipsChargeCalculator $charges,
    ) {}

    /**
     * Construye el JSON RIPS según el Documento Técnico 1 v002 (26 de junio de 2026), Resolución 948 de 2026.
     *
     * Un dato que falta se informa como null para que la pre-validación lo señale: nunca se inventa.
     *
     * @param  array{
     *     cups_code?: string|null,
     *     cie10_code?: string|null,
     *     cie11_code?: string|null,
     *     cie11_name?: string|null,
     *     authorization_number?: string|null,
     *     siras_registration_number?: string|null,
     *     user_type_code?: string|null,
     * }  $overrides
     * @return array{
     *     numDocumentoIdObligado: string,
     *     numFactura: string|null,
     *     tipoNota: string|null,
     *     numNota: string|null,
     *     usuarios: array<int, array<string, mixed>>,
     * }
     */
    public function serialize(
        Tenant $tenant,
        ClinicalEncounter $encounter,
        RipsOperationType $operationType,
        ?HealthInvoice $invoice = null,
        ?string $noteNumber = null,
        array $overrides = [],
    ): array {
        $encounter->loadMissing([
            'patient',
            'professional',
            'payerContract',
            'evolution',
            'diagnoses',
            'procedures.cupsProcedure',
            'appointment',
        ]);

        $overrides = array_map($this->clean(...), $overrides);
        $patient = $encounter->patient;
        $timezone = $tenant->timezone !== '' ? $tenant->timezone : (string) config('clinica.display_timezone', 'America/Bogota');
        $userType = $overrides['user_type_code'] ?? RipsReference::userType($encounter);

        $context = [
            'prestador' => $this->clean($tenant->reps_code),
            'fecha' => $encounter->opened_at->setTimezone($timezone)->format('Y-m-d H:i'),
            'autorizacion' => $overrides['authorization_number'] ?? $this->clean($encounter->authorization_number),
            'profesional' => $this->professionalIdentification($encounter->professional),
            'diagnosticos' => $this->diagnoses($encounter, $overrides),
        ];

        return [
            'numDocumentoIdObligado' => $this->nitWithoutVerificationDigit($tenant),
            'numFactura' => $operationType === RipsOperationType::RipsSinFactura ? null : $invoice?->invoice_number,
            'tipoNota' => $operationType->tipoNotaCode(),
            'numNota' => $operationType->tipoNotaCode() !== null ? $noteNumber : null,
            'usuarios' => [
                [
                    'tipoDocumentoIdentificacion' => $patient?->document_type->value,
                    'numDocumentoIdentificacion' => $patient?->document_number_encrypted,
                    'tipoUsuario' => $userType,
                    'fechaNacimiento' => $patient?->birth_date->toDateString(),
                    'codSexo' => $patient?->biological_sex->value,
                    'codPaisResidencia' => $patient?->residence_country_code,
                    'codMunicipioResidencia' => $patient?->residence_country_code === '170' ? $this->clean($patient->municipality_code) : null,
                    'codZonaTerritorialResidencia' => $patient?->residence_country_code === '170' ? $this->clean($patient->zone_code) : null,
                    'incapacidad' => $encounter->disability_issued ? 'SI' : 'NO',
                    'consecutivo' => 1,
                    'codPaisOrigen' => $patient?->originCountryCode(),
                    'registroSIRAS' => $overrides['siras_registration_number'] ?? $this->clean($encounter->siras_registration_number),
                    'servicios' => $this->services($encounter, $operationType, $invoice, $overrides, $context, $userType),
                ],
            ],
        ];
    }

    /**
     * @param  array<string, string|null>  $overrides
     * @param  array<string, mixed>  $context
     * @return array<string, list<array<string, mixed>>>
     */
    private function services(
        ClinicalEncounter $encounter,
        RipsOperationType $operationType,
        ?HealthInvoice $invoice,
        array $overrides,
        array $context,
        ?string $userType,
    ): array {
        // Sin FEV o con modalidad distinta a evento, los valores se informan en cero.
        $reportsValues = $operationType !== RipsOperationType::RipsSinFactura && RipsReference::reportsValues($encounter);

        /** @var Collection<int, ClinicalProcedure> $clinical */
        $clinical = $encounter->procedures->reject(RipsReference::isOtherService(...))->values();
        /** @var Collection<int, ClinicalProcedure> $other */
        $other = $encounter->procedures->filter(RipsReference::isOtherService(...))->values();

        $medications = $this->medications($encounter, $context, $reportsValues);
        $otherServices = $this->otherServices($other, $context, $reportsValues);

        // DT1 no tiene cantidad en consultas ni procedimientos: cada unidad es un registro.
        $units = $clinical->flatMap(static fn (ClinicalProcedure $procedure): array => array_fill(0, max(1, $procedure->quantity), $procedure))->values();
        /** @var list<int> $values */
        $values = $units->map(static fn (ClinicalProcedure $procedure): int => (int) round((float) ($procedure->unit_value ?? 0)))->all();

        if (! $reportsValues) {
            $values = array_fill(0, count($values), 0);
        } elseif ($invoice !== null) {
            $fixed = array_sum(array_column($medications, 'vrServicio')) + array_sum(array_column($otherServices, 'vrServicio'));
            $values = $this->charges->allocate($values, (int) round((float) $invoice->subtotal_amount - $fixed));
        }

        $consultations = [];
        $procedures = [];
        $overrideCups = $overrides['cups_code'] ?? null;
        $hasConsultation = $clinical->contains(RipsReference::isConsultation(...));

        foreach ($units as $index => $procedure) {
            $isConsultation = RipsReference::isConsultation($procedure);
            $code = $procedure->cups_code;

            // La corrección de CUPS aplica al primer registro principal: consulta si existe, si no procedimiento.
            if ($overrideCups !== null && ($isConsultation || ! $hasConsultation)) {
                $code = $overrideCups;
                $overrideCups = null;
            }

            if ($isConsultation) {
                $consultations[] = $this->consultation($encounter, $procedure, $code, $values[$index], count($consultations) + 1, $context);
            } else {
                $procedures[] = $this->procedure($encounter, $procedure, $code, $values[$index], count($procedures) + 1, $hasConsultation, $context);
            }
        }

        $services = [
            'consultas' => $consultations,
            'procedimientos' => $procedures,
            'medicamentos' => $medications,
            'otrosServicios' => $otherServices,
        ];

        $services = $this->applyModeratorPayment($services, $encounter, $operationType, $invoice, $userType);

        // Preparación estructural para urgencias futuras sin refactorizar el serializador
        if ($encounter->encounter_type === EncounterType::EmergencyFuture) {
            $services['urgencias'] = [];
        }

        return $services;
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function consultation(ClinicalEncounter $encounter, ClinicalProcedure $procedure, string $code, int $value, int $sequence, array $context): array
    {
        $dx = $context['diagnosticos'];

        return [
            'codPrestador' => $context['prestador'],
            'fechaInicioAtencion' => $context['fecha'],
            'numAutorizacion' => $context['autorizacion'],
            'codConsulta' => $code,
            'modalidadGrupoServicioTecSal' => $encounter->modality_code,
            'grupoServicios' => $procedure->service_group_code,
            'codServicio' => RipsReference::serviceCode($encounter, $procedure),
            'finalidadTecnologiaSalud' => $encounter->attention_purpose_code,
            'causaMotivoAtencion' => $encounter->external_cause_code,
            'codDiagnosticoPrincipal' => $dx['cie10'][0],
            'codDiagnosticoPrincipalCIE11' => $dx['cie11'][0]['code'],
            'nomCodDiagnosticoPrincipalCIE11' => $dx['cie11'][0]['name'],
            'codDiagnosticoRelacionado1' => $dx['cie10'][1],
            'codDiagnosticoRelacionado1CIE11' => $dx['cie11'][1]['code'],
            'nomCodDiagnosticoRelacionado1CIE11' => $dx['cie11'][1]['name'],
            'codDiagnosticoRelacionado2' => $dx['cie10'][2],
            'codDiagnosticoRelacionado2CIE11' => $dx['cie11'][2]['code'],
            'nomCodDiagnosticoRelacionado2CIE11' => $dx['cie11'][2]['name'],
            'codDiagnosticoRelacionado3' => $dx['cie10'][3],
            'codDiagnosticoRelacionado3CIE11' => $dx['cie11'][3]['code'],
            'nomCodDiagnosticoRelacionado3CIE11' => $dx['cie11'][3]['name'],
            'tipoDiagnosticoPrincipal' => $dx['confirmation'],
            'tipoDocumentoIdentificacion' => $context['profesional']['type'],
            'numDocumentoIdentificacion' => $context['profesional']['number'],
            'vrServicio' => $value,
            ...$this->noModeratorPayment(),
            'codigoVIDA' => null,
            'consecutivo' => $sequence,
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function procedure(ClinicalEncounter $encounter, ClinicalProcedure $procedure, string $code, int $value, int $sequence, bool $fromConsultation, array $context): array
    {
        $dx = $context['diagnosticos'];

        return [
            'codPrestador' => $context['prestador'],
            'fechaInicioAtencion' => $context['fecha'],
            'idMIPRES' => null,
            'numAutorizacion' => $context['autorizacion'],
            'codProcedimiento' => $code,
            'viaIngresoServicioSalud' => $fromConsultation ? '02' : '01',
            'modalidadGrupoServicioTecSal' => $encounter->modality_code,
            'grupoServicios' => $procedure->service_group_code,
            'codServicio' => RipsReference::serviceCode($encounter, $procedure),
            'finalidadTecnologiaSalud' => $encounter->attention_purpose_code,
            'tipoDocumentoIdentificacion' => $context['profesional']['type'],
            'numDocumentoIdentificacion' => $context['profesional']['number'],
            'codDiagnosticoPrincipal' => $dx['cie10'][0],
            'codDiagnosticoPrincipalCIE11' => $dx['cie11'][0]['code'],
            'nomCodDiagnosticoPrincipalCIE11' => $dx['cie11'][0]['name'],
            'codDiagnosticoRelacionado' => $dx['cie10'][1],
            'codDiagnosticoRelacionadoCIE11' => $dx['cie11'][1]['code'],
            'nomCodDiagnosticoRelacionadoCIE11' => $dx['cie11'][1]['name'],
            'codComplicacion' => $dx['complication_cie10'],
            'codComplicacionCIE11' => $dx['complication_cie11']['code'],
            'nomCodComplicacionCIE11' => $dx['complication_cie11']['name'],
            'vrServicio' => $value,
            ...$this->noModeratorPayment(),
            'codigoVIDA' => null,
            'consecutivo' => $sequence,
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return list<array<string, mixed>>
     */
    private function medications(ClinicalEncounter $encounter, array $context, bool $reportsValues): array
    {
        $dx = $context['diagnosticos'];
        $items = [];

        foreach ($this->charges->dispensedMedications($encounter) as $index => $item) {
            $rx = $item['prescription'];
            $code = $this->clean(is_string($rx['ium_code'] ?? null) ? $rx['ium_code'] : null)
                ?? $this->clean(is_string($rx['cum_code'] ?? null) ? $rx['cum_code'] : null);
            $duration = is_string($rx['duration'] ?? null) && preg_match('/\d+/', $rx['duration'], $match) === 1 ? (int) $match[0] : null;
            $days = is_numeric($rx['treatment_days'] ?? null) ? (int) $rx['treatment_days'] : $duration;
            $unitValue = $reportsValues ? $item['unit_value'] : 0;
            $total = round($item['quantity'] * $unitValue, 2);

            // Campos M09-M12: solo aplican a preparaciones magistrales (RVC065).
            $items[] = [
                'codPrestador' => $context['prestador'],
                'idMIPRES' => null,
                'fechaDispensAdmon' => $context['fecha'],
                'codDiagnosticoPrincipal' => $dx['cie10'][0],
                'codDiagnosticoPrincipalCIE11' => $dx['cie11'][0]['code'],
                'nomCodDiagnosticoPrincipalCIE11' => $dx['cie11'][0]['name'],
                'codDiagnosticoRelacionado' => $dx['cie10'][1],
                'codDiagnosticoRelacionadoCIE11' => $dx['cie11'][1]['code'],
                'nomCodDiagnosticoRelacionadoCIE11' => $dx['cie11'][1]['name'],
                'tipoMedicamento' => '01',
                'codTecnologiaSalud' => $code !== null ? strtoupper($code) : null,
                'nomTecnologiaSalud' => null,
                'concentracionMedicamento' => 0,
                'unidadMedida' => 0,
                'formaFarmaceutica' => null,
                'unidadMinDispensa' => $this->dispenseUnit($rx),
                'cantidadMedicamento' => $item['quantity'],
                'diasTratamiento' => $days !== null ? max(1, $days) : null,
                'tipoDocumentoIdentificacion' => $context['profesional']['type'],
                'numDocumentoIdentificacion' => $context['profesional']['number'],
                'vrUnitMedicamento' => $unitValue,
                // Exclusivo de gestores farmacéuticos con compra directa de la EPS (M28).
                'vrDispensacion' => 0,
                'vrServicio' => floor($total) === $total ? (int) $total : $total,
                ...$this->noModeratorPayment(),
                'codigoVIDA' => null,
                'consecutivo' => $index + 1,
            ];
        }

        return $items;
    }

    /**
     * @param  Collection<int, ClinicalProcedure>  $procedures
     * @param  array<string, mixed>  $context
     * @return list<array<string, mixed>>
     */
    private function otherServices(Collection $procedures, array $context, bool $reportsValues): array
    {
        $items = [];

        foreach ($procedures as $procedure) {
            $type = substr($procedure->service_group_code, strlen(RipsReference::OTHER_SERVICE_PREFIX));
            // S09 y S10 aplican a dispositivos, servicios complementarios y honorarios.
            $needsProfessional = in_array($type, ['01', '04', '05'], true);
            $unitValue = $reportsValues ? (int) round((float) ($procedure->unit_value ?? 0)) : 0;
            $quantity = max(1, $procedure->quantity);

            $items[] = [
                'codPrestador' => $context['prestador'],
                'numAutorizacion' => $context['autorizacion'],
                'idMIPRES' => null,
                'fechaSuministroTecnologia' => $context['fecha'],
                'tipoOS' => $type,
                'codTecnologiaSalud' => $procedure->cups_code,
                'nomTecnologiaSalud' => $type === '01' ? mb_substr($procedure->description, 0, 200) : null,
                'cantidadOS' => $quantity,
                'tipoDocumentoIdentificacion' => $needsProfessional ? $context['profesional']['type'] : null,
                'numDocumentoIdentificacion' => $needsProfessional ? $context['profesional']['number'] : null,
                'vrUnitOS' => $unitValue,
                'vrDispensacion' => 0,
                'vrServicio' => $unitValue * $quantity,
                ...$this->noModeratorPayment(),
                'codigoVIDA' => null,
                'consecutivo' => count($items) + 1,
            ];
        }

        return $items;
    }

    /**
     * El pago moderador se registra en un solo registro (P18, M21).
     *
     * @param  array<string, list<array<string, mixed>>>  $services
     * @return array<string, list<array<string, mixed>>>
     */
    private function applyModeratorPayment(
        array $services,
        ClinicalEncounter $encounter,
        RipsOperationType $operationType,
        ?HealthInvoice $invoice,
        ?string $userType,
    ): array {
        $concept = RipsReference::moderatorConcept($userType);
        $amount = (int) round((float) ($invoice !== null ? $invoice->copay_amount : ($encounter->appointment->copay_amount ?? 0)));

        if ($operationType === RipsOperationType::RipsSinFactura || $concept === RipsReference::CONCEPT_NOT_APPLICABLE || $amount <= 0) {
            return $services;
        }

        foreach ($services as $section => $items) {
            if ($items !== []) {
                $services[$section][0]['conceptoRecaudo'] = $concept;
                $services[$section][0]['valorPagoModerador'] = $amount;

                break;
            }
        }

        return $services;
    }

    /**
     * @return array{conceptoRecaudo: string, valorPagoModerador: int, numFEVPagoModerador: null}
     */
    private function noModeratorPayment(): array
    {
        return [
            'conceptoRecaudo' => RipsReference::CONCEPT_NOT_APPLICABLE,
            'valorPagoModerador' => 0,
            // Número de la FEV expedida al usuario por el recaudo; la app aún no emite ese documento.
            'numFEVPagoModerador' => null,
        ];
    }

    /**
     * @param  array<string, string|null>  $overrides
     * @return array{
     *     cie10: array{0: string|null, 1: string|null, 2: string|null, 3: string|null},
     *     cie11: array<int, array{code: string|null, name: string|null}>,
     *     confirmation: string|null,
     *     complication_cie10: string|null,
     *     complication_cie11: array{code: string|null, name: string|null},
     * }
     */
    private function diagnoses(ClinicalEncounter $encounter, array $overrides): array
    {
        $order = [
            DiagnosisRole::Principal->value,
            DiagnosisRole::Relacionado1->value,
            DiagnosisRole::Relacionado2->value,
            DiagnosisRole::Relacionado3->value,
        ];
        $bySystem = static fn (DiagnosisSystem $system): Collection => $encounter->diagnoses
            ->filter(static fn (ClinicalDiagnosis $dx): bool => $dx->system === $system && $dx->diagnosis_role !== DiagnosisRole::Complicacion)
            ->sortBy(static fn (ClinicalDiagnosis $dx): int => (int) array_search($dx->diagnosis_role->value, $order, true))
            ->values();
        $complication = static fn (DiagnosisSystem $system): ?ClinicalDiagnosis => $encounter->diagnoses
            ->first(static fn (ClinicalDiagnosis $dx): bool => $dx->system === $system && $dx->diagnosis_role === DiagnosisRole::Complicacion);

        $cie10 = $bySystem(DiagnosisSystem::Cie10);
        $principal = $cie10->first(static fn (ClinicalDiagnosis $dx): bool => $dx->diagnosis_role === DiagnosisRole::Principal);
        $related = $cie10->reject(static fn (ClinicalDiagnosis $dx): bool => $dx === $principal)->values();
        $cie11 = $bySystem(DiagnosisSystem::Cie11);
        $cie11Slots = [];

        foreach (range(0, 3) as $slot) {
            $cie11Slots[$slot] = ['code' => $cie11->get($slot)?->code, 'name' => $cie11->get($slot)?->description];
        }

        if (($overrides['cie11_code'] ?? null) !== null) {
            $cie11Slots[0]['code'] = $overrides['cie11_code'];
        }

        if (($overrides['cie11_name'] ?? null) !== null) {
            $cie11Slots[0]['name'] = $overrides['cie11_name'];
        }

        return [
            'cie10' => [
                $overrides['cie10_code'] ?? $principal?->code,
                $related->get(0)?->code,
                $related->get(1)?->code,
                $related->get(2)?->code,
            ],
            'cie11' => $cie11Slots,
            'confirmation' => ($principal ?? $cie11->first())?->confirmation_type->value,
            'complication_cie10' => $complication(DiagnosisSystem::Cie10)?->code,
            'complication_cie11' => [
                'code' => $complication(DiagnosisSystem::Cie11)?->code,
                'name' => $complication(DiagnosisSystem::Cie11)?->description,
            ],
        ];
    }

    /**
     * @return array{type: string|null, number: string|null}
     */
    private function professionalIdentification(?Professional $professional): array
    {
        $type = $this->clean($professional?->document_type);

        return [
            'type' => $type !== null ? strtoupper($type) : null,
            'number' => $this->clean($professional?->document_number),
        ];
    }

    /**
     * @param  array<string, mixed>  $prescription
     */
    private function dispenseUnit(array $prescription): ?int
    {
        if (is_numeric($prescription['dispense_unit_code'] ?? null)) {
            return (int) $prescription['dispense_unit_code'];
        }

        $measure = $prescription['unit_measure'] ?? null;

        return RipsReference::dispenseUnit(is_string($measure) ? $measure : null);
    }

    private function nitWithoutVerificationDigit(Tenant $tenant): string
    {
        return preg_replace('/\D/', '', explode('-', (string) ($tenant->nit ?? ''))[0]) ?? '';
    }

    private function clean(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
