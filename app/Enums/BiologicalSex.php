<?php

declare(strict_types=1);

namespace App\Enums;

enum BiologicalSex: string
{
    case Male = 'M';
    case Female = 'F';
    case Intersex = 'I';

    public function label(): string
    {
        return match ($this) {
            self::Male => 'Masculino',
            self::Female => 'Femenino',
            self::Intersex => 'Indeterminado / Intersexual',
        };
    }
}
