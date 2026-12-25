<?php

declare(strict_types=1);

namespace App\Enums;

enum RipsOperationType: string
{
    case FevRips = 'fev_rips';
    case RipsSinFactura = 'rips_sin_factura';
    case NotaAjuste = 'nota_ajuste';
    case NotaCredito = 'nota_credito';
    case NotaDebito = 'nota_debito';

    public function label(): string
    {
        return match ($this) {
            self::FevRips => 'FEV + RIPS',
            self::RipsSinFactura => 'RIPS sin factura (RS)',
            self::NotaAjuste => 'Nota de ajuste (NA)',
            self::NotaCredito => 'Nota crédito (NC)',
            self::NotaDebito => 'Nota débito (ND)',
        };
    }

    public function tipoNotaCode(): ?string
    {
        return match ($this) {
            self::FevRips => null,
            self::RipsSinFactura => 'RS',
            self::NotaAjuste => 'NA',
            self::NotaCredito => 'NC',
            self::NotaDebito => 'ND',
        };
    }
}
