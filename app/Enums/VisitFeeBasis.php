<?php

declare(strict_types=1);

namespace App\Enums;

enum VisitFeeBasis: string
{
    case Fixed = 'fixed';
    case Percentage = 'percentage';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Fixed => 'Tarifa fija por visita',
            self::Percentage => 'Porcentaje de lo atendido',
            self::Manual => 'Valor manual',
        };
    }
}
