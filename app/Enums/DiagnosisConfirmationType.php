<?php

declare(strict_types=1);

namespace App\Enums;

enum DiagnosisConfirmationType: string
{
    case ImpresionDiagnostica = '01';
    case ConfirmadoNuevo = '02';
    case ConfirmadoRepetido = '03';

    public function label(): string
    {
        return match ($this) {
            self::ImpresionDiagnostica => '01 · Impresión diagnóstica',
            self::ConfirmadoNuevo => '02 · Confirmado nuevo',
            self::ConfirmadoRepetido => '03 · Confirmado repetido',
        };
    }
}
