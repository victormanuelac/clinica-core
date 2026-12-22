<?php

declare(strict_types=1);

namespace App\Services\Rips;

use App\Enums\RipsOperationType;
use App\Models\ClinicalEncounter;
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

        $addRule = static function (string $code) use (&$errors, $catalog): void {
            if (! isset($catalog[$code])) {
                return;
            }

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
        $firstConsulta = $consultas[0] ?? null;

        if (! is_array($firstConsulta) || trim((string) ($firstConsulta['codConsulta'] ?? '')) === '') {
            $addRule('RVC018');
        }

        if ($encounter->diagnoses->isEmpty() || (is_array($firstConsulta) && trim((string) ($firstConsulta['codDiagnosticoPrincipal'] ?? '')) === '' && trim((string) ($firstConsulta['codDiagnosticoPrincipalCIE11'] ?? '')) === '')) {
            $addRule('RVC010');
        }

        if (
            in_array($operationType, [RipsOperationType::FevRips, RipsOperationType::NotaAjuste], true)
            && $encounter->payerContract !== null
            && trim((string) $encounter->payerContract->cucon_code) === ''
        ) {
            $addRule('RVC014');
        }

        if (
            in_array($operationType, [RipsOperationType::FevRips, RipsOperationType::NotaAjuste], true)
            && $encounter->payer_contract_id === null
            && $invoice !== null
        ) {
            $addRule('RVC014');
        }

        if ($encounter->external_cause_code === '22' && trim((string) ($encounter->siras_registration_number ?? '')) === '') {
            $addRule('RVC022');
        }

        if (is_array($firstConsulta)) {
            $serviceAmount = (int) ($firstConsulta['vrServicio'] ?? 0);
            $copayAmount = (int) ($firstConsulta['valorPagoModerador'] ?? 0);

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

        return $errors;
    }
}
