<?php

declare(strict_types=1);

namespace App\Enums;

enum ClinicalDocumentType: string
{
    case Prescription = 'prescription';
    case Orders = 'orders';
    case Summary = 'summary';

    public function label(): string
    {
        return match ($this) {
            self::Prescription => 'Fórmula médica',
            self::Orders => 'Órdenes médicas e interconsultas',
            self::Summary => 'Resumen de atención clínica',
        };
    }

    public function codePrefix(): string
    {
        return match ($this) {
            self::Prescription => 'RX',
            self::Orders => 'ORD',
            self::Summary => 'RES',
        };
    }
}
