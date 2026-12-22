<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentModality: string
{
    case Evento = 'evento';
    case Capita = 'capita';
    case Paquete = 'paquete';
    case Particular = 'particular';

    public function label(): string
    {
        return match ($this) {
            self::Evento => 'Pago por evento',
            self::Capita => 'Capitación',
            self::Paquete => 'Paquete / Grupo',
            self::Particular => 'Particular',
        };
    }
}
