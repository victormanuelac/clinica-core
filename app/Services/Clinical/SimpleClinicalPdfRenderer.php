<?php

declare(strict_types=1);

namespace App\Services\Clinical;

use App\Contracts\Clinical\ClinicalDocumentPdfRendererInterface;
use App\Enums\ClinicalDocumentType;
use App\Models\ClinicalDocumentToken;
use App\Models\ClinicalEncounter;
use App\Models\Tenant;
use App\Support\Pdf\PlainTextPdfBuilder;

readonly class SimpleClinicalPdfRenderer implements ClinicalDocumentPdfRendererInterface
{
    public function __construct(
        private PlainTextPdfBuilder $pdfBuilder,
    ) {}

    public function render(
        Tenant $tenant,
        ClinicalEncounter $encounter,
        ClinicalDocumentToken $token,
        ClinicalDocumentType $documentType,
        string $verificationUrl,
    ): string {
        $encounter->loadMissing(['patient', 'professional.user', 'evolution', 'diagnoses', 'procedures', 'addenda.author']);

        $professional = $encounter->professional;
        $doctorUser = $professional?->user;
        $doctorName = $doctorUser !== null ? $doctorUser->name : 'Profesional';
        $rethus = $professional !== null ? $professional->rethus_number : 'N/D';
        $specialty = $professional !== null ? $professional->specialty : '';

        $lines = [
            strtoupper($tenant->name).' | NIT: '.($tenant->nit ?? 'N/D').' | REPS: '.($tenant->reps_code ?? 'SIN-REPS'),
            $documentType->label().' | Doc: '.$token->document_number.' | Atencion: '.$encounter->encounter_number,
            'Fecha emision (Bogota): '.$token->issued_at->setTimezone($tenant->timezone)->format('Y-m-d H:i:s'),
            'Profesional: '.$doctorName.' | ReTHUS: '.$rethus.' | '.$specialty,
            str_repeat('-', 78),
        ];

        $patient = $encounter->patient;

        if ($patient !== null) {
            $lines[] = 'Paciente: '.$patient->full_name_encrypted.' | '.$patient->document_type->value.' '.$patient->document_number_encrypted;
        }

        $evolution = $encounter->evolution;

        if ($documentType === ClinicalDocumentType::Prescription) {
            $lines[] = 'FORMULA MEDICA:';
            $items = $evolution !== null ? ($evolution->prescriptions_encrypted ?? []) : [];

            if ($items === []) {
                $lines[] = '  (Sin medicamentos formulados registrados en esta atencion)';
            } else {
                foreach ($items as $idx => $item) {
                    $lines[] = sprintf(
                        '  %d. %s - %s, %s (%s)',
                        $idx + 1,
                        $item['medication'],
                        $item['dosage'],
                        $item['frequency'],
                        $item['duration'],
                    );
                }
            }
        } elseif ($documentType === ClinicalDocumentType::Orders) {
            $lines[] = 'ORDENES MEDICAS E INTERCONSULTAS:';
            $orders = $evolution !== null ? ($evolution->orders_encrypted ?? []) : [];

            if ($orders === []) {
                $lines[] = '  (Sin ordenes registradas en esta atencion)';
            } else {
                foreach ($orders as $idx => $order) {
                    $lines[] = sprintf(
                        '  %d. [%s - %s] %s',
                        $idx + 1,
                        $order['order_type'],
                        $order['priority'],
                        $order['description'],
                    );
                }
            }
        } else {
            $lines[] = 'RESUMEN CLINICO (SOAP):';
            $lines[] = '  Motivo: '.($evolution !== null ? ($evolution->chief_complaint_encrypted ?? 'N/D') : 'N/D');
            $lines[] = '  Subjetivo: '.($evolution !== null ? ($evolution->subjective_encrypted ?? 'N/D') : 'N/D');
            $lines[] = '  Objetivo: '.($evolution !== null ? ($evolution->objective_encrypted ?? 'N/D') : 'N/D');
            $lines[] = '  Analisis: '.($evolution !== null ? ($evolution->analysis_encrypted ?? 'N/D') : 'N/D');
            $lines[] = '  Plan: '.($evolution !== null ? ($evolution->plan_encrypted ?? 'N/D') : 'N/D');

            if ($encounter->diagnoses->isNotEmpty()) {
                $lines[] = 'DIAGNOSTICOS:';
                foreach ($encounter->diagnoses as $dx) {
                    $lines[] = sprintf('  - %s %s: %s (%s)', strtoupper($dx->system->value), $dx->code, $dx->description, $dx->diagnosis_role->label());
                }
            }

            if ($encounter->addenda->isNotEmpty()) {
                $lines[] = 'NOTAS ACLARATORIAS INMUTABLES:';
                foreach ($encounter->addenda as $addendum) {
                    $author = $addendum->author;
                    $lines[] = sprintf(
                        '  - [%s] %s: %s',
                        $addendum->reason,
                        $author !== null ? $author->name : 'Profesional',
                        $addendum->addendum_text_encrypted,
                    );
                }
            }
        }

        $lines[] = str_repeat('-', 78);
        $lines[] = 'Verificacion QR publica (sin datos clinicos ni diagnosticos):';
        $lines[] = $verificationUrl;
        $lines[] = 'Huella SHA-256: '.$token->document_hash_sha256;

        return $this->pdfBuilder->build($lines);
    }
}
