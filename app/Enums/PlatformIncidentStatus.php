<?php

declare(strict_types=1);

namespace App\Enums;

enum PlatformIncidentStatus: string
{
    case Scheduled = 'scheduled';
    case Investigating = 'investigating';
    case Identified = 'identified';
    case Monitoring = 'monitoring';
    case Resolved = 'resolved';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Programado',
            self::Investigating => 'Investigando',
            self::Identified => 'Causa identificada',
            self::Monitoring => 'En seguimiento',
            self::Resolved => 'Resuelto',
        };
    }

    public function isActive(): bool
    {
        return $this !== self::Resolved;
    }
}
