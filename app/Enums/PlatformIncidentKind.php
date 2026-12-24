<?php

declare(strict_types=1);

namespace App\Enums;

enum PlatformIncidentKind: string
{
    case Incident = 'incident';
    case Maintenance = 'maintenance';

    public function label(): string
    {
        return match ($this) {
            self::Incident => 'Incidente',
            self::Maintenance => 'Mantenimiento programado',
        };
    }
}
