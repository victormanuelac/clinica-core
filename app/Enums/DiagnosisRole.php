<?php

declare(strict_types=1);

namespace App\Enums;

enum DiagnosisRole: string
{
    case Principal = 'principal';
    case Relacionado1 = 'relacionado_1';
    case Relacionado2 = 'relacionado_2';
    case Relacionado3 = 'relacionado_3';
    case Complicacion = 'complicacion';

    public function label(): string
    {
        return match ($this) {
            self::Principal => 'Principal',
            self::Relacionado1 => 'Relacionado 1',
            self::Relacionado2 => 'Relacionado 2',
            self::Relacionado3 => 'Relacionado 3',
            self::Complicacion => 'Complicación',
        };
    }
}
