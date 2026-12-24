<?php

declare(strict_types=1);

namespace App\Enums;

enum BillingMode: string
{
    case FluviaAuto = 'fluvia_auto';
    case ManualCourtesy = 'manual_courtesy';

    public function label(): string
    {
        return match ($this) {
            self::FluviaAuto => 'Facturación automática Fluvia',
            self::ManualCourtesy => 'Cortesía / Piloto (sin cobro automático)',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::FluviaAuto => 'info',
            self::ManualCourtesy => 'alt',
        };
    }
}
