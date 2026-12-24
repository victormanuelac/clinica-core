<?php

declare(strict_types=1);

namespace App\Enums;

enum LandlordRole: string
{
    case SuperAdmin = 'superadmin';
    case Operations = 'operations';
    case Auditor = 'auditor';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'SuperAdmin SaaS',
            self::Operations => 'Operaciones SaaS',
            self::Auditor => 'Auditor Landlord',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::SuperAdmin => 'brand',
            self::Operations => 'info',
            self::Auditor => 'neutral',
        };
    }

    public function canManageTenants(): bool
    {
        return in_array($this, [self::SuperAdmin, self::Operations], true);
    }

    public function canManagePlans(): bool
    {
        return in_array($this, [self::SuperAdmin, self::Operations], true);
    }

    public function canArchiveOrDeleteTenants(): bool
    {
        return $this === self::SuperAdmin;
    }
}
