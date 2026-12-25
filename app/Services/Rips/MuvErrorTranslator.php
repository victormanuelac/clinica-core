<?php

declare(strict_types=1);

namespace App\Services\Rips;

use App\Enums\ValidationSeverity;

readonly class MuvErrorTranslator
{
    /**
     * Traduce un código de regla MUV/SISPRO a explicación accionable para el facturador.
     *
     * @param  array{
     *     rule_code?: string,
     *     severity?: string,
     *     field_path?: string,
     *     muv_message?: string,
     * }  $rawError
     * @return array{
     *     rule_code: string,
     *     severity: string,
     *     field_path: string,
     *     muv_message: string,
     *     friendly_hint: string,
     * }
     */
    public function translate(array $rawError): array
    {
        $code = strtoupper(trim((string) ($rawError['rule_code'] ?? 'MUV001')));

        /** @var array<string, array{severity?: string, field_path?: string, message?: string, friendly_hint?: string}> $rules */
        $rules = function_exists('app') && app()->bound('config')
            ? config('rips_rules.rules', [])
            : (require dirname(__DIR__, 3).'/config/rips_rules.php')['rules'];
        $known = $rules[$code] ?? null;

        $severityInput = strtolower((string) ($rawError['severity'] ?? ($known['severity'] ?? 'error')));
        $severityEnum = ValidationSeverity::tryFrom($severityInput);
        $severity = $severityEnum !== null ? $severityEnum->value : ValidationSeverity::Error->value;

        $fieldPath = trim((string) ($rawError['field_path'] ?? ($known['field_path'] ?? 'usuarios')));
        $muvMessage = trim((string) ($rawError['muv_message'] ?? ($known['message'] ?? 'Regla de validación rechazada por el MUV.')));

        $friendlyHint = is_array($known) && isset($known['friendly_hint'])
            ? (string) $known['friendly_hint']
            : sprintf(
                'Revise el campo %s según la regla %s y emita una Nota de Ajuste (NA) o reprocese el envío sin anular la factura.',
                $fieldPath !== '' ? $fieldPath : 'reportado',
                $code,
            );

        return [
            'rule_code' => $code !== '' ? $code : 'MUV001',
            'severity' => $severity,
            'field_path' => $fieldPath !== '' ? $fieldPath : 'usuarios',
            'muv_message' => $muvMessage,
            'friendly_hint' => $friendlyHint,
        ];
    }
}
