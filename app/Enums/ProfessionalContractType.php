<?php

declare(strict_types=1);

namespace App\Enums;

enum ProfessionalContractType: string
{
    case Staff = 'staff';
    case VisitingSpecialist = 'visiting_specialist';

    public function label(): string
    {
        return match ($this) {
            self::Staff => 'Planta',
            self::VisitingSpecialist => 'Especialista visitante',
        };
    }

    public function isVisiting(): bool
    {
        return $this === self::VisitingSpecialist;
    }
}
