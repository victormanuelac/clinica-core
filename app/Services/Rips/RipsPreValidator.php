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
        $hasCupsCatalog = CupsProcedure::query()->exists();
        $hasDiagnosisCatalog = DiagnosisCode::query()->exists();

        if ($consultas === []) {
            $addRule('RVC018');
            $addRule('RVC010');

            if ($encounter->external_cause_code === '22' && trim((string) ($encounter->siras_registration_number ?? '')) === '') {
                $addRule('RVC022');
            }
        }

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
}
