<?php

declare(strict_types=1);

namespace App\Enums;

enum TenantStatus: string
{
    case Trial = 'trial';
    case Active = 'active';
    case Suspended = 'suspended';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Trial => 'En prueba',
            self::Active => 'Activa',
            self::Suspended => 'Suspendida',
            self::Archived => 'Archivada',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Trial => 'warning',
            self::Active => 'success',
            self::Suspended => 'danger',
            self::Archived => 'neutral',
        };
    }

    public function allowsAccess(): bool
    {
        return in_array($this, [self::Trial, self::Active], true);
    }

    public function isActiveFlag(): bool
    {
        return $this->allowsAccess();
    }
}
