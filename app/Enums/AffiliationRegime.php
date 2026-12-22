<?php

declare(strict_types=1);

namespace App\Enums;

enum AffiliationRegime: string
{
    case Contributivo = 'contributivo';
    case Subsidiado = 'subsidiado';
    case Especial = 'especial';
    case Particular = 'particular';
    case Otro = 'otro';

    public function label(): string
    {
        return match ($this) {
            self::Contributivo => 'Contributivo',
            self::Subsidiado => 'Subsidiado',
            self::Especial => 'Régimen especial / Excepción',
            self::Particular => 'Particular',
            self::Otro => 'Otro / No asegurado',
        };
    }
}
