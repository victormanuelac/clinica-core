<?php

declare(strict_types=1);

namespace App\Enums;

enum SubscriptionStatus: string
{
    case Trialing = 'trialing';
    case PendingActivation = 'pending_activation';
    case Active = 'active';
    case PastDue = 'past_due';
    case Suspended = 'suspended';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Trialing => 'En prueba',
            self::PendingActivation => 'Pendiente de pago inicial',
            self::Active => 'Al día',
            self::PastDue => 'En gracia (mora)',
            self::Suspended => 'Suspendida por mora',
            self::Cancelled => 'Cancelada',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Trialing => 'warning',
            self::PendingActivation => 'accent',
            self::Active => 'success',
            self::PastDue => 'warning',
            self::Suspended => 'danger',
            self::Cancelled => 'neutral',
        };
    }
}
