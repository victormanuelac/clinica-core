<?php

declare(strict_types=1);

namespace App\Enums;

enum MuvStatus: string
{
    case Pending = 'pending';
    case Prevalidated = 'prevalidated';
    case Queued = 'queued';
    case Validated = 'validated';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendiente',
            self::Prevalidated => 'Pre-validado local',
            self::Queued => 'En cola MUV',
            self::Validated => 'Validado con CUV',
            self::Rejected => 'Rechazado por reglas',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Pending => 'neutral',
            self::Prevalidated => 'info',
            self::Queued => 'accent',
            self::Validated => 'success',
            self::Rejected => 'danger',
        };
    }
}
