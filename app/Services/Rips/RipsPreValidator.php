<?php

declare(strict_types=1);

namespace App\Services\Rips;

use App\Enums\RipsOperationType;
use App\Models\ClinicalEncounter;
use App\Models\CupsProcedure;
use App\Models\DiagnosisCode;
use App\Models\HealthInvoice;
use App\Models\Tenant;

readonly class RipsPreValidator
{
    /**
     * Evalúa reglas versionables de Resolución 948/2026 sobre el payload RIPS generado.
     *
     * @param  array<string, mixed>  $payload
     * @return array<int, array{
     *     rule_code: string,
     *     severity: string,
     *     field_path: string,
     *     muv_message: string,
     *     friendly_hint: string,
     * }>
     */
    public function validate(
        array $payload,
        Tenant $tenant,
        ClinicalEncounter $encounter,
        RipsOperationType $operationType,
        ?HealthInvoice $invoice = null,
    ): array {
        /** @var array<string, array{severity: string, field_path: string, message: string, friendly_hint: string}> $catalog */
        $catalog = (array) config('rips_rules.rules', []);
        $errors = [];

        $addedCodes = [];
        $addRule = static function (string $code) use (&$errors, &$addedCodes, $catalog): void {
            if (! isset($catalog[$code]) || isset($addedCodes[$code])) {
                return;
            }

            $addedCodes[$code] = true;
            $definition = $catalog[$code];
            $errors[] = [
                'rule_code' => $code,
                'severity' => $definition['severity'],
                'field_path' => $definition['field_path'],
                'muv_message' => $definition['message'],
                'friendly_hint' => $definition['friendly_hint'],
            ];
        };

        if (trim((string) ($tenant->reps_code ?? '')) === '') {
            $addRule('RVC001');
        }

        if (trim((string) ($payload['numDocumentoIdObligado'] ?? '')) === '') {
            $addRule('RVC002');
        }

        /** @var array<int, array<string, mixed>> $users */
        $users = $payload['usuarios'] ?? [];
        $firstUser = $users[0] ?? [];
        /** @var array<string, mixed> $services */
        $services = is_array($firstUser['servicios'] ?? null) ? $firstUser['servicios'] : [];
        /** @var array<int, array<string, mixed>> $consultas */
        $consultas = is_array($services['consultas'] ?? null) ? $services['consultas'] : [];
        /** @var array<int, array<string, mixed>> $procedimientos */
        $procedimientos = is_array($services['procedimientos'] ?? null) ? $services['procedimientos'] : [];
        /** @var array<int, array<string, mixed>> $otrosServicios */
        $otrosServicios = is_array($services['otrosServicios'] ?? null) ? $services['otrosServicios'] : [];
        $hasCupsCatalog = CupsProcedure::query()->exists();
        $hasDiagnosisCatalog = DiagnosisCode::query()->exists();

        if ($consultas === [] && $procedimientos === [] && $otrosServicios === []) {
            $addRule('RVC018');
            $addRule('RVC010');

            if ($encounter->external_cause_code === '22' && trim((string) ($encounter->siras_registration_number ?? '')) === '') {
                $addRule('RVC022');
            }
        }

        $patientSex = strtoupper(trim((string) ($firstUser['codSexo'] ?? ($encounter->patient?->biological_sex->value ?? ''))));
        $patientAgeYears = $encounter->patient?->birth_date !== null
            ? (int) $encounter->patient->birth_date->diffInYears($encounter->opened_at)
            : null;

        foreach ($consultas as $consulta) {
            $codConsulta = trim((string) ($consulta['codConsulta'] ?? ''));

            if ($codConsulta === '') {
                $addRule('RVC018');
            } elseif ($hasCupsCatalog && ! CupsProcedure::query()->active()->where('code', $codConsulta)->exists()) {
                $addRule('RVC018');
            }

            $codDxPrincipal = trim((string) ($consulta['codDiagnosticoPrincipal'] ?? ''));
            $codDxCie11 = trim((string) ($consulta['codDiagnosticoPrincipalCIE11'] ?? ''));

            if ($codDxPrincipal === '' && $codDxCie11 === '') {
                $addRule('RVC010');
            } else {
                if ($codDxPrincipal !== '' && $hasDiagnosisCatalog && ! DiagnosisCode::query()->active()->where('code', $codDxPrincipal)->exists()) {
                    $addRule('RVC010');
                }

                if ($codDxCie11 !== '' && $hasDiagnosisCatalog && ! DiagnosisCode::query()->active()->where('code', $codDxCie11)->exists()) {
                    $addRule('RVC010');
                }

                if (
                    ($codDxPrincipal !== '' && $this->hasDemographicDiagnosisConflict($codDxPrincipal, $patientSex, $patientAgeYears))
                    || ($codDxCie11 !== '' && $this->hasDemographicDiagnosisConflict($codDxCie11, $patientSex, $patientAgeYears))
                ) {
                    $addRule('RVC025');
                }
            }

            $cuconInPayload = trim((string) ($consulta['cucon'] ?? ''));

            if (in_array($operationType, [RipsOperationType::FevRips, RipsOperationType::NotaAjuste], true)) {
                $contract = $encounter->payerContract;

                if ($contract !== null && $cuconInPayload === '') {
                    $addRule('RVC014');
                } elseif ($contract !== null && ! $contract->isValidOn($encounter->opened_at)) {
                    $addRule('RVC014');
                } elseif ($contract === null && $invoice !== null && $cuconInPayload === '') {
                    $addRule('RVC014');
                }
            }

            $sirasInPayload = trim((string) ($consulta['numRegistroSIRAS'] ?? ''));

            if ($encounter->external_cause_code === '22' && $sirasInPayload === '') {
                $addRule('RVC022');
            }

            $serviceAmount = (int) ($consulta['vrServicio'] ?? 0);
            $copayAmount = (int) ($consulta['valorPagoModerador'] ?? 0);

            if ($copayAmount > $serviceAmount && $operationType === RipsOperationType::FevRips) {
                $addRule('RVC040');
            }
        }

        foreach ($procedimientos as $procedimiento) {
            $codProc = trim((string) ($procedimiento['codProcedimiento'] ?? ''));

            if ($codProc === '' || ($hasCupsCatalog && ! CupsProcedure::query()->active()->where('code', $codProc)->exists())) {
                $addRule('RVC019');
            }

            $codDxProc = trim((string) ($procedimiento['codDiagnosticoPrincipal'] ?? ''));

            if ($codDxProc === '') {
                $addRule('RVC010');
            } elseif ($this->hasDemographicDiagnosisConflict($codDxProc, $patientSex, $patientAgeYears)) {
                $addRule('RVC025');
            }

            if ($encounter->external_cause_code === '22' && trim((string) ($procedimiento['numRegistroSIRAS'] ?? '')) === '') {
                $addRule('RVC022');
            }
        }

        $numFactura = $payload['numFactura'] ?? null;
        $tipoNota = $payload['tipoNota'] ?? null;

        if ($operationType === RipsOperationType::RipsSinFactura && ($numFactura !== null || $tipoNota !== null)) {
            $addRule('RVC050');
        }

        if ($operationType === RipsOperationType::NotaAjuste && ($tipoNota !== 'RS' || trim((string) ($numFactura ?? '')) === '')) {
            $addRule('RVC050');
        }

        if (
            in_array($operationType, [RipsOperationType::FevRips, RipsOperationType::NotaAjuste], true)
            && $invoice !== null
            && $numFactura !== $invoice->invoice_number
        ) {
            $addRule('FEV002');
        }

        return $errors;
    }

    /**
     * Valida consistencia básica sexo biológico / edad frente a diagnósticos CIE-10 y CIE-11 (Res. 948/2026).
     */
    private function hasDemographicDiagnosisConflict(string $code, string $sex, ?int $ageYears): bool
    {
        $upper = strtoupper(trim($code));

        if ($upper === '') {
            return false;
        }

        // Diagnósticos obstétricos o ginecológicos exclusivos de sexo femenino (CIE-10 O00-O99, N70-N98, Z32-Z36; CIE-11 JA*)
        $femaleOnly = preg_match('/^(O\d{2}|N7[0-7]|N8\d|N9[0-8]|Z3[2-6]|JA\d)/', $upper) === 1;

        if ($femaleOnly && $sex === 'M') {
            return true;
        }

        // Diagnósticos urológicos/genitales exclusivos de sexo masculino (CIE-10 N40-N51, C60-C63; CIE-11 GA90-GA91)
        $maleOnly = preg_match('/^(N4\d|N5[0-1]|C6[0-3]|GA9[0-1])/', $upper) === 1;

        if ($maleOnly && $sex === 'F') {
            return true;
        }

        // Diagnósticos perinatales/neonatales (CIE-10 P00-P96; CIE-11 KA*) en pacientes mayores de 1 año
        $perinatalOnly = preg_match('/^(P\d{2}|KA\d)/', $upper) === 1;

        if ($perinatalOnly && $ageYears !== null && $ageYears > 1) {
            return true;
        }

        return false;
    }
}
