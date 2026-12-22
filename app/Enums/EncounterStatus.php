<?php

declare(strict_types=1);

namespace App\Enums;

enum EncounterStatus: string
{
    case Open = 'open';
    case ClosedSigned = 'closed_signed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Borrador editable',
            self::ClosedSigned => 'Cerrada y firmada',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Open => 'accent',
            self::ClosedSigned => 'success',
        };
    }
}
