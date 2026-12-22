<?php

declare(strict_types=1);

namespace App\Services\Rips;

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

        $nitDigits = preg_replace('/[^0-9]/', '', (string) ($tenant->nit ?? '')) ?: '';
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
            ->filter(static fn (ClinicalDiagnosis $d): bool => in_array($d->diagnosis_role, [
                DiagnosisRole::Relacionado1,
                DiagnosisRole::Relacionado2,
                DiagnosisRole::Relacionado3,
            ], true))
            ->values();

        $principalDiagnosis = $cie10Principal ?? $fallbackPrincipal;
        $principalCode = $principalDiagnosis !== null ? $principalDiagnosis->code : null;
        $professionalDocument = $professional !== null ? $professional->rethus_number : '';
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

        $consultationProcedure = $encounter->procedures->firstWhere('service_group_code', '01')
            ?? $encounter->procedures->first();

        if ($consultationProcedure !== null) {
            $consultations[] = [
                'codPrestador' => $tenant->reps_code ?? '',
                'fechaInicioAtencion' => $encounter->opened_at->setTimezone($timezone)->format('Y-m-d H:i'),
                'numAutorizacion' => $encounter->authorization_number,
                'codConsulta' => $consultationProcedure->cups_code,
                'modalidadGrupoServicioTecSal' => $encounter->modality_code,
                'grupoServicios' => '01',
                'codServicio' => 328,
                'finalidadTecnologiaSalud' => $encounter->attention_purpose_code,
                'causaMotivoAtencion' => $encounter->external_cause_code,
                'codDiagnosticoPrincipal' => $principalCode,
                'codDiagnosticoPrincipalCIE11' => $cie11Principal?->code,
                'nomDiagnosticoPrincipalCIE11' => $cie11Principal?->description,
                'codDiagnosticoRelacionado1' => $relatedCodes->get(0)?->code,
                'codDiagnosticoRelacionado2' => $relatedCodes->get(1)?->code,
                'codDiagnosticoRelacionado3' => $relatedCodes->get(2)?->code,
                'tipoDiagnosticoPrincipal' => $principalDiagnosis !== null ? $principalDiagnosis->confirmation_type->value : '01',
                'tipoDocumentoIdentificacion' => 'CC',
                'numDocumentoIdentificacion' => $professionalDocument,
                'cucon' => $contract?->cucon_code,
                'numRegistroSIRAS' => $encounter->siras_registration_number,
                'vrServicio' => $serviceValue,
                'conceptoRecaudo' => $copayValue > 0 ? '02' : '05',
                'valorPagoModerador' => $copayValue,
                'numFEVPagoModerador' => $numFactura,
                'consecutivo' => 1,
            ];
        }

        $procConsecutivo = 1;

        foreach ($encounter->procedures->where('service_group_code', '!=', '01') as $proc) {
            $procedures[] = [
                'codPrestador' => $tenant->reps_code ?? '',
                'fechaInicioAtencion' => $encounter->opened_at->setTimezone($timezone)->format('Y-m-d H:i'),
                'idMIPRES' => null,
                'numAutorizacion' => $encounter->authorization_number,
                'codProcedimiento' => $proc->cups_code,
                'viaIngresoServicioSalud' => '01',
                'modalidadGrupoServicioTecSal' => $encounter->modality_code,
                'grupoServicios' => $proc->service_group_code,
                'codServicio' => 328,
                'finalidadTecnologiaSalud' => $encounter->attention_purpose_code,
                'tipoDocumentoIdentificacion' => 'CC',
                'numDocumentoIdentificacion' => $professionalDocument,
                'codDiagnosticoPrincipal' => $principalCode,
                'codDiagnosticoRelacionado' => $relatedCodes->get(0)?->code,
                'codComplicacion' => null,
                'cucon' => $contract?->cucon_code,
                'numRegistroSIRAS' => $encounter->siras_registration_number,
                'vrServicio' => (int) round((float) ($proc->unit_value ?? 0) * $proc->quantity),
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
                $medicamentos[] = [
                    'codPrestador' => $tenant->reps_code ?? '',
                    'numAutorizacion' => $encounter->authorization_number,
                    'idMIPRES' => null,
                    'fechaDispensAdmon' => $encounter->opened_at->setTimezone($timezone)->format('Y-m-d H:i'),
                    'codDiagnosticoPrincipal' => $principalCode,
                    'tipoMedicamento' => '01',
                    'nomTecnologiaSalud' => $rx['medication'],
                    'concentracionMedicamento' => 0,
                    'unidadMedida' => 0,
                    'formaFarmaceutica' => null,
                    'unidadMinDispensa' => 1,
                    'cantidadMedicamento' => 1,
                    'diasTratamiento' => 30,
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
            'otrosServicios' => [],
        ];

        // Preparación estructural para urgencias futuras sin refactorizar el serializador
        if ($encounter->encounter_type === EncounterType::EmergencyFuture) {
            $servicios['urgencias'] = [];
        }

        return [
            'numDocumentoIdObligado' => $nitDigits,
            'numFactura' => $numFactura,
            'tipoNota' => $operationType->tipoNotaCode(),
            'numNota' => $operationType->tipoNotaCode() !== null ? $noteNumber : null,
            'usuarios' => [
                [
                    'tipoDocumentoIdentificacion' => $patient?->document_type->value ?? 'CC',
                    'numDocumentoIdentificacion' => $patientDocument,
                    'tipoUsuario' => $patient?->affiliation_regime?->value === 'subsidiado' ? '02' : '01',
                    'fechaNacimiento' => $patient?->birth_date->toDateString(),
                    'codSexo' => $patient?->biological_sex->value ?? 'M',
                    'codPaisResidencia' => '170',
                    'codMunicipioResidencia' => $patient !== null ? $patient->municipality_code : '76001',
                    'codZonaTerritorialResidencia' => $patient !== null ? $patient->zone_code : '01',
                    'incapacidad' => 'NO',
                    'codPaisOrigen' => '170',
                    'codigoVIDA' => $patient?->vida_code,
                    'consecutivo' => 1,
                    'servicios' => $servicios,
                ],
            ],
        ];
    }
}
