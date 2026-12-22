<?php

declare(strict_types=1);

namespace App\Enums;

enum DiagnosisSystem: string
{
    case Cie10 = 'cie10';
    case Cie11 = 'cie11';

    public function label(): string
    {
        return match ($this) {
            self::Cie10 => 'CIE-10',
            self::Cie11 => 'CIE-11',
        };
    }
}
