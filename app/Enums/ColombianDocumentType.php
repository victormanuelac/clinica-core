<?php

declare(strict_types=1);

namespace App\Enums;

enum ColombianDocumentType: string
{
    case Cc = 'CC';
    case Ti = 'TI';
    case Ce = 'CE';
    case Pa = 'PA';
    case Rc = 'RC';
    case Cn = 'CN';
    case Pe = 'PE';
    case Pt = 'PT';
    case Sc = 'SC';

    public function label(): string
    {
        return match ($this) {
            self::Cc => 'Cédula de ciudadanía',
            self::Ti => 'Tarjeta de identidad',
            self::Ce => 'Cédula de extranjería',
            self::Pa => 'Pasaporte',
            self::Rc => 'Registro civil',
            self::Cn => 'Certificado de nacido vivo',
            self::Pe => 'Permiso especial de permanencia',
            self::Pt => 'Permiso por protección temporal',
            self::Sc => 'Salvoconducto',
        };
    }
}
