<?php

declare(strict_types=1);

namespace App\Enums;

enum AppointmentStatus: string
{
    case Scheduled = 'scheduled';
    case Confirmed = 'confirmed';
    case Arrived = 'arrived';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Programada',
            self::Confirmed => 'Confirmada',
            self::Arrived => 'En sala',
            self::InProgress => 'En atención',
            self::Completed => 'Atendida',
            self::Cancelled => 'Cancelada',
            self::NoShow => 'Inasistencia',
        };
    }

    public function occupiesSlot(): bool
    {
        return $this !== self::Cancelled;
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Scheduled => 'info',
            self::Confirmed, self::Completed => 'success',
            self::Arrived, self::InProgress => 'accent',
            self::Cancelled, self::NoShow => 'danger',
        };
    }
}
