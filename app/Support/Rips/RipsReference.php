<?php

declare(strict_types=1);

namespace App\Support\Rips;

use App\Enums\AffiliationRegime;
use App\Enums\PaymentModality;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalProcedure;

/**
 * Acceso a las tablas de referencia SISPRO (config/rips_tables.php) y a las derivaciones que dependen de ellas.
 */
final readonly class RipsReference
{
    public const string USER_TYPE_SOAT = '10';

    public const string USER_TYPE_PRIVATE = '12';

    public const string CONCEPT_NOT_APPLICABLE = '05';

    /** Prefijo interno para CUPS de catálogo que se reportan en `otrosServicios` (OS01…OS05 = TipoOtrosServicios). */
    public const string OTHER_SERVICE_PREFIX = 'OS';

    /**
     * @return array<int|string, mixed>
     */
    public static function table(string $name): array
    {
        return (array) config('rips_tables.'.$name, []);
    }

    /**
     * @return array<int|string, string>
     */
    public static function options(string $name): array
    {
        $options = [];

        foreach (self::table($name) as $code => $entry) {
            $options[$code] = is_array($entry) ? (string) $entry['name'] : (string) $entry;
        }

        return $options;
    }

    public static function has(string $table, string|int|null $code): bool
    {
        return $code !== null && $code !== '' && array_key_exists($code, self::table($table));
    }

    public static function isConsultation(ClinicalProcedure $procedure): bool
    {
        return str_starts_with($procedure->cups_code, '890') && ! self::isOtherService($procedure);
    }

    public static function isOtherService(ClinicalProcedure $procedure): bool
    {
        return str_starts_with($procedure->service_group_code, self::OTHER_SERVICE_PREFIX);
    }

    /**
     * Tipo de usuario según la cobertura al momento de la atención (U03).
     */
    public static function userType(ClinicalEncounter $encounter): ?string
    {
        if ($encounter->user_type_code !== null && $encounter->user_type_code !== '') {
            return $encounter->user_type_code;
        }

        $contract = $encounter->payerContract;

        if ($contract === null || $contract->payment_modality === PaymentModality::Particular) {
            return self::USER_TYPE_PRIVATE;
        }

        return match ($encounter->patient?->affiliation_regime) {
            AffiliationRegime::Contributivo => '01',
            AffiliationRegime::Subsidiado => '04',
            AffiliationRegime::Otro => '05',
            AffiliationRegime::Especial => '06',
            AffiliationRegime::Particular => self::USER_TYPE_PRIVATE,
            null => null,
        };
    }

    /**
     * Concepto de recaudo permitido por el numeral 1.8 del Documento Técnico 1.
     */
    public static function moderatorConcept(?string $userType): string
    {
        return match ($userType) {
            '01', '02', '03', '06', '07', '13' => '02',
            '04' => '01',
            '11' => '03',
            default => self::CONCEPT_NOT_APPLICABLE,
        };
    }

    /**
     * Solo «pago por evento» reporta valores; las demás modalidades informan cero (C17, P16, M18, S11).
     */
    public static function reportsValues(ClinicalEncounter $encounter): bool
    {
        return in_array(
            $encounter->payerContract?->payment_modality,
            [null, PaymentModality::Evento, PaymentModality::Particular],
            true,
        );
    }

    /**
     * Código UPR para las abreviaturas del catálogo de medicamentos (M13).
     */
    public static function dispenseUnit(?string $unitMeasure): ?int
    {
        return match (strtoupper(trim((string) $unitMeasure))) {
            'TAB' => 66,
            'CAP' => 14,
            'AMP' => 1,
            'INH' => 37,
            'VIAL' => 75,
            'FCO' => 13,
            'TUB' => 73,
            'SOB' => 78,
            default => null,
        };
    }

    public static function serviceCode(ClinicalEncounter $encounter, ClinicalProcedure $procedure): ?int
    {
        $code = $procedure->service_code
            ?? $procedure->cupsProcedure->service_code
            ?? $encounter->professional?->service_code;

        return $code !== null && $code !== '' ? (int) $code : null;
    }
}
