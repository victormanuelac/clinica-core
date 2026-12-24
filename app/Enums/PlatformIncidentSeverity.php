<?php

declare(strict_types=1);

namespace App\Enums;

enum PlatformIncidentSeverity: string
{
    case Info = 'info';
    case Degraded = 'degraded';
    case Outage = 'outage';

    public function label(): string
    {
        return match ($this) {
            self::Info => 'Informativo',
            self::Degraded => 'Servicio degradado',
            self::Outage => 'Interrupción crítica',
        };
    }
}
