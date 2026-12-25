<?php

declare(strict_types=1);

namespace App\Services\Rips;

use App\Enums\AffiliationRegime;
use App\Enums\DiagnosisRole;
use App\Enums\DiagnosisSystem;
use App\Enums\EncounterType;
use App\Enums\RipsOperationType;
use App\Models\ClinicalDiagnosis;
use App\Models\ClinicalEncounter;
use App\Models\HealthInvoice;
use App\Models\Tenant;

readonly class Rips2026JsonSerializer
{
    /**
     * Construye el JSON RIPS conforme a la Resolución 948 de 2026 (DT 1 y 2 SISPRO).
     *
     * @param  array{
     *     cups_code?: string|null,
     *     cie10_code?: string|null,
     *     cie11_code?: string|null,
     *     cie11_name?: string|null,
     *     cucon?: string|null,
     *     authorization_number?: string|null,
     *     siras_registration_number?: string|null,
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
            'professional.user',
            'payerContract',
            'evolution',
            'diagnoses',
            'procedures',
            'appointment',
        ]);

        $patient = $encounter->patient;
        $professional = $encounter->professional;
        $evolution = $encounter->evolution;
        $contract = $encounter->payerContract;
        $timezone = $tenant->timezone !== '' ? $tenant->timezone : (string) config('clinica.display_timezone', 'America/Bogota');

        // DT1 Res. 948/2026: numDocumentoIdObligado corresponde al NIT base sin dígito de verificación.
        $rawNit = (string) ($tenant->nit ?? '');
        $nitBase = explode('-', $rawNit)[0];
        $nitDigits = preg_replace('/[^0-9]/', '', $nitBase) ?: '';

        $numFactura = $operationType === RipsOperationType::RipsSinFactura
            ? null
            : $invoice?->invoice_number;

        $cie10Principal = $encounter->diagnoses
            ->first(static fn (ClinicalDiagnosis $d): bool => $d->diagnosis_role === DiagnosisRole::Principal && $d->system === DiagnosisSystem::Cie10);
        $cie11Principal = $encounter->diagnoses
            ->first(static fn (ClinicalDiagnosis $d): bool => $d->system === DiagnosisSystem::Cie11);
        $fallbackPrincipal = $encounter->diagnoses->firstWhere('diagnosis_role', DiagnosisRole::Principal)
            ?? $encounter->diagnoses->first();

        $relatedCodes = $encounter->diagnoses
            ->filter(static fn (ClinicalDiagnosis $d): bool => $d->system === DiagnosisSystem::Cie10
                && in_array($d->diagnosis_role, [
                    DiagnosisRole::Relacionado1,
                    DiagnosisRole::Relacionado2,
                    DiagnosisRole::Relacionado3,
                ], true))
            ->values();

        $principalDiagnosis = $cie10Principal ?? $fallbackPrincipal;
        $overrideCie10 = $this->cleanOverride($overrides['cie10_code'] ?? null);
        $overrideCie11Code = $this->cleanOverride($overrides['cie11_code'] ?? null);
        $overrideCie11Name = $this->cleanOverride($overrides['cie11_name'] ?? null);
        $overrideCups = $this->cleanOverride($overrides['cups_code'] ?? null);
        $overrideCucon = $this->cleanOverride($overrides['cucon'] ?? null);
        $overrideAuthorization = $this->cleanOverride($overrides['authorization_number'] ?? null);
        $overrideSiras = $this->cleanOverride($overrides['siras_registration_number'] ?? null);

        $principalCode = $overrideCie10 ?? ($principalDiagnosis !== null ? $principalDiagnosis->code : null);
        $cie11Code = $overrideCie11Code ?? $cie11Principal?->code;
        $cie11Name = $overrideCie11Name ?? $cie11Principal?->description;
        $cuconCode = $overrideCucon ?? $contract?->cucon_code;
        $authorizationNumber = $overrideAuthorization ?? $encounter->authorization_number;
        $sirasNumber = $overrideSiras ?? $encounter->siras_registration_number;

        $professionalDocType = is_string($professional?->document_type) && trim($professional->document_type) !== ''
            ? strtoupper(trim($professional->document_type))
            : 'CC';
        $professionalDocument = is_string($professional?->document_number) && trim($professional->document_number) !== ''
            ? trim($professional->document_number)
            : ($professional !== null ? $professional->rethus_number : '');
        $patientDocument = $patient !== null ? $patient->document_number_encrypted : '';
        $appointment = $encounter->appointment;

        $serviceValue = $invoice !== null
            ? (int) round((float) $invoice->subtotal_amount)
            : (int) round((float) $encounter->procedures->sum(static fn ($p): float => (float) ($p->unit_value ?? 0) * $p->quantity));

        $copayValue = $invoice !== null
            ? (int) round((float) $invoice->copay_amount)
            : (int) round((float) ($appointment !== null ? $appointment->copay_amount : 0));

        $consultations = [];
        $procedures = [];

        $consultationProcedures = $encounter->procedures
            ->filter(static fn ($proc): bool => $proc->service_group_code === '01')
            ->values();

        if ($consultationProcedures->isEmpty() && $overrideCups !== null) {
            $consultations[] = [
                'codPrestador' => $tenant->reps_code ?? '',
                'fechaInicioAtencion' => $encounter->opened_at->setTimezone($timezone)->format('Y-m-d H:i'),
                'numAutorizacion' => $authorizationNumber,
                'codConsulta' => $overrideCups,
                'modalidadGrupoServicioTecSal' => $encounter->modality_code,
                'grupoServicios' => '01',
                'codServicio' => 328,
                'finalidadTecnologiaSalud' => $encounter->attention_purpose_code,
                'causaMotivoAtencion' => $encounter->external_cause_code,
                'codDiagnosticoPrincipal' => $principalCode,
                'codDiagnosticoPrincipalCIE11' => $cie11Code,
                'nomDiagnosticoPrincipalCIE11' => $cie11Name,
                'codDiagnosticoRelacionado1' => $relatedCodes->get(0)?->code,
                'codDiagnosticoRelacionado2' => $relatedCodes->get(1)?->code,
                'codDiagnosticoRelacionado3' => $relatedCodes->get(2)?->code,
                'tipoDiagnosticoPrincipal' => $principalDiagnosis !== null ? $principalDiagnosis->confirmation_type->value : '01',
                'tipoDocumentoIdentificacion' => $professionalDocType,
                'numDocumentoIdentificacion' => $professionalDocument,
                'cucon' => $cuconCode,
                'numRegistroSIRAS' => $sirasNumber,
                'vrServicio' => $serviceValue,
                'conceptoRecaudo' => $copayValue > 0 ? '02' : '05',
                'valorPagoModerador' => $copayValue,
                'numFEVPagoModerador' => $copayValue > 0 ? $numFactura : null,
                'consecutivo' => 1,
            ];
        } else {
            $consultConsecutivo = 1;

            foreach ($consultationProcedures as $idx => $consultationProcedure) {
                $isFirst = $idx === 0;
                $itemServiceValue = $isFirst
                    ? $serviceValue
                    : (int) round((float) ($consultationProcedure->unit_value ?? 0) * $consultationProcedure->quantity);
                $itemCopay = $isFirst ? $copayValue : 0;

                $consultations[] = [
                    'codPrestador' => $tenant->reps_code ?? '',
                    'fechaInicioAtencion' => $encounter->opened_at->setTimezone($timezone)->format('Y-m-d H:i'),
                    'numAutorizacion' => $authorizationNumber,
                    'codConsulta' => $isFirst && $overrideCups !== null ? $overrideCups : $consultationProcedure->cups_code,
                    'modalidadGrupoServicioTecSal' => $encounter->modality_code,
                    'grupoServicios' => '01',
                    'codServicio' => 328,
                    'finalidadTecnologiaSalud' => $encounter->attention_purpose_code,
                    'causaMotivoAtencion' => $encounter->external_cause_code,
                    'codDiagnosticoPrincipal' => $principalCode,
                    'codDiagnosticoPrincipalCIE11' => $cie11Code,
                    'nomDiagnosticoPrincipalCIE11' => $cie11Name,
                    'codDiagnosticoRelacionado1' => $relatedCodes->get(0)?->code,
                    'codDiagnosticoRelacionado2' => $relatedCodes->get(1)?->code,
                    'codDiagnosticoRelacionado3' => $relatedCodes->get(2)?->code,
                    'tipoDiagnosticoPrincipal' => $principalDiagnosis !== null ? $principalDiagnosis->confirmation_type->value : '01',
                    'tipoDocumentoIdentificacion' => $professionalDocType,
                    'numDocumentoIdentificacion' => $professionalDocument,
                    'cucon' => $cuconCode,
                    'numRegistroSIRAS' => $sirasNumber,
                    'vrServicio' => $itemServiceValue,
                    'conceptoRecaudo' => $itemCopay > 0 ? '02' : '05',
                    'valorPagoModerador' => $itemCopay,
                    'numFEVPagoModerador' => $itemCopay > 0 ? $numFactura : null,
                    'consecutivo' => $consultConsecutivo++,
                ];
            }
        }

        $procConsecutivo = 1;
        $otrosConsecutivo = 1;
        $otrosServicios = [];

        foreach ($encounter->procedures->where('service_group_code', '!=', '01') as $proc) {
            $itemTotal = (int) round((float) ($proc->unit_value ?? 0) * $proc->quantity);

            if ($proc->service_group_code === '04') {
                $otrosServicios[] = [
                    'codPrestador' => $tenant->reps_code ?? '',
                    'numAutorizacion' => $authorizationNumber,
                    'idMIPRES' => null,
                    'fechaSuministroTecnologia' => $encounter->opened_at->setTimezone($timezone)->format('Y-m-d H:i'),
                    'tipoOS' => '01',
                    'codTecnologiaSalud' => $proc->cups_code,
                    'nomTecnologiaSalud' => $proc->description,
                    'cantidadOS' => max(1, $proc->quantity),
                    'tipoDocumentoIdentificacion' => $professionalDocType,
                    'numDocumentoIdentificacion' => $professionalDocument,
                    'vrUnitOS' => (int) round((float) ($proc->unit_value ?? 0)),
                    'vrServicio' => $itemTotal,
                    'valorDispensacion' => $itemTotal,
                    'conceptoRecaudo' => '05',
                    'valorPagoModerador' => 0,
                    'numFEVPagoModerador' => null,
                    'consecutivo' => $otrosConsecutivo++,
                ];

                continue;
            }

            $procedures[] = [
                'codPrestador' => $tenant->reps_code ?? '',
                'fechaInicioAtencion' => $encounter->opened_at->setTimezone($timezone)->format('Y-m-d H:i'),
                'idMIPRES' => null,
                'numAutorizacion' => $authorizationNumber,
                'codProcedimiento' => $proc->cups_code,
                'viaIngresoServicioSalud' => '01',
                'modalidadGrupoServicioTecSal' => $encounter->modality_code,
                'grupoServicios' => $proc->service_group_code,
                'codServicio' => 328,
                'finalidadTecnologiaSalud' => $encounter->attention_purpose_code,
                'tipoDocumentoIdentificacion' => $professionalDocType,
                'numDocumentoIdentificacion' => $professionalDocument,
                'codDiagnosticoPrincipal' => $principalCode,
                'codDiagnosticoRelacionado' => $relatedCodes->get(0)?->code,
                'codComplicacion' => null,
                'cucon' => $cuconCode,
                'numRegistroSIRAS' => $sirasNumber,
                'vrServicio' => $itemTotal,
                'conceptoRecaudo' => '05',
                'valorPagoModerador' => 0,
                'numFEVPagoModerador' => null,
                'consecutivo' => $procConsecutivo++,
            ];
        }

        $medicamentos = [];
        $dispensingTotal = (int) round((float) $encounter->dispensing_amount);
        $prescriptions = $evolution !== null ? ($evolution->prescriptions_encrypted ?? []) : [];

        if ($dispensingTotal > 0 && $prescriptions !== []) {
            $medConsecutivo = 1;
            $perItem = intdiv($dispensingTotal, count($prescriptions));

            foreach ($prescriptions as $rx) {
                $cumCode = is_string($rx['cum_code'] ?? null) && trim($rx['cum_code']) !== ''
                    ? strtoupper(trim($rx['cum_code']))
                    : null;
                $iumCode = is_string($rx['ium_code'] ?? null) && trim($rx['ium_code']) !== ''
                    ? strtoupper(trim($rx['ium_code']))
                    : null;
                $rawConcentration = is_string($rx['concentration'] ?? null) ? $rx['concentration'] : '';
                $numericConcentration = preg_match('/(\d+(?:\.\d+)?)/', $rawConcentration, $concMatch) === 1
                    ? (float) $concMatch[1]
                    : 0;
                $days = isset($rx['treatment_days'])
                    ? max(1, (int) $rx['treatment_days'])
                    : (preg_match('/(\d+)/', $rx['duration'], $durMatch) === 1 ? max(1, (int) $durMatch[1]) : 30);
                $qty = isset($rx['quantity'])
                    ? max(1, (int) $rx['quantity'])
                    : 1;

                $medicamentos[] = [
                    'codPrestador' => $tenant->reps_code ?? '',
                    'numAutorizacion' => $authorizationNumber,
                    'idMIPRES' => null,
                    'fechaDispensAdmon' => $encounter->opened_at->setTimezone($timezone)->format('Y-m-d H:i'),
                    'codDiagnosticoPrincipal' => $principalCode,
                    'tipoMedicamento' => '01',
                    'codTecnologiaSalud' => $cumCode ?? $iumCode,
                    'nomTecnologiaSalud' => $rx['medication'],
                    'concentracionMedicamento' => $numericConcentration,
                    'unidadMedida' => 0,
                    'formaFarmaceutica' => is_string($rx['pharmaceutical_form'] ?? null) && trim($rx['pharmaceutical_form']) !== ''
                        ? trim($rx['pharmaceutical_form'])
                        : null,
                    'unidadMinDispensa' => 1,
                    'cantidadMedicamento' => $qty,
                    'diasTratamiento' => $days,
                    'tipoDocumentoIdentificacion' => $patient?->document_type->value ?? 'CC',
                    'numDocumentoIdentificacion' => $patientDocument,
                    'vrUnitMedicamento' => $perItem,
                    'vrServicio' => $perItem,
                    'valorDispensacion' => $perItem,
                    'conceptoRecaudo' => '05',
                    'valorPagoModerador' => 0,
                    'numFEVPagoModerador' => null,
                    'consecutivo' => $medConsecutivo++,
                ];
            }
        }

        $servicios = [
            'consultas' => $consultations,
            'procedimientos' => $procedures,
            'medicamentos' => $medicamentos,
            'otrosServicios' => $otrosServicios,
        ];

        // Preparación estructural para urgencias futuras sin refactorizar el serializador
        if ($encounter->encounter_type === EncounterType::EmergencyFuture) {
            $servicios['urgencias'] = [];
        }

        $tipoUsuario = match ($patient?->affiliation_regime) {
            AffiliationRegime::Subsidiado => '02',
            AffiliationRegime::Especial => '04',
            AffiliationRegime::Particular => '05',
            AffiliationRegime::Otro => '08',
            default => '01',
        };

        $municipalityCode = is_string($patient?->municipality_code) && trim($patient->municipality_code) !== ''
            ? trim($patient->municipality_code)
            : '76001';

        $zoneCode = is_string($patient?->zone_code) && trim($patient->zone_code) !== ''
            ? trim($patient->zone_code)
            : '01';

        return [
            'numDocumentoIdObligado' => $nitDigits,
            'numFactura' => $numFactura,
            'tipoNota' => $operationType->tipoNotaCode(),
            'numNota' => $operationType->tipoNotaCode() !== null ? $noteNumber : null,
            'usuarios' => [
                [
                    'tipoDocumentoIdentificacion' => $patient?->document_type->value ?? 'CC',
                    'numDocumentoIdentificacion' => $patientDocument,
                    'tipoUsuario' => $tipoUsuario,
                    'fechaNacimiento' => $patient?->birth_date->toDateString(),
                    'codSexo' => $patient?->biological_sex->value ?? 'M',
                    'codPaisResidencia' => '170',
                    'codMunicipioResidencia' => $municipalityCode,
                    'codZonaTerritorialResidencia' => $zoneCode,
                    'incapacidad' => 'NO',
                    'codPaisOrigen' => '170',
                    'codigoVIDA' => $patient?->vida_code,
                    'consecutivo' => 1,
                    'servicios' => $servicios,
                ],
            ],
        ];
    }

    private function cleanOverride(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
