<?php

declare(strict_types=1);

namespace App\Enums;

enum VisitScheduleStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Confirmed = 'confirmed';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Published => 'Publicada',
            self::Confirmed => 'Confirmada',
            self::Completed => 'Completada',
            self::Cancelled => 'Cancelada',
        };
    }

    public function acceptsBookings(): bool
    {
        return match ($this) {
            self::Published, self::Confirmed => true,
            default => false,
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Draft => 'neutral',
            self::Published => 'alt',
            self::Confirmed => 'success',
            self::Completed => 'info',
            self::Cancelled => 'danger',
        };
    }
}
