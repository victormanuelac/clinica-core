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
    case Superseded = 'superseded';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendiente',
            self::Prevalidated => 'Pre-validado local',
            self::Queued => 'En cola MUV',
            self::Validated => 'Validado con CUV',
            self::Rejected => 'Rechazado por reglas',
            self::Superseded => 'Reemplazado por FEV',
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
            self::Superseded => 'neutral',
        };
    }

    /**
     * Estados que ya no requieren gestión ni consumen el plazo de radicación.
     *
     * @return array<int, self>
     */
    public static function settled(): array
    {
        return [self::Validated, self::Superseded];
    }
}
