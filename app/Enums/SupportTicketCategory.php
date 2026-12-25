<?php

declare(strict_types=1);

namespace App\Enums;

enum SupportTicketCategory: string
{
    case Agenda = 'agenda';
    case Hce = 'hce';
    case Pacientes = 'pacientes';
    case RipsMuv = 'rips_muv';
    case FluviaErp = 'fluvia_erp';
    case FacturacionSaas = 'facturacion_saas';
    case Acceso = 'acceso';
    case Otro = 'otro';

    public function label(): string
    {
        return match ($this) {
            self::Agenda => 'Agenda y Google Calendar',
            self::Hce => 'Historia clínica (HCE)',
            self::Pacientes => 'Pacientes y admisión',
            self::RipsMuv => 'FEV-RIPS / MUV',
            self::FluviaErp => 'Integración Fluvia ERP',
            self::FacturacionSaas => 'Plan y facturación SaaS',
            self::Acceso => 'Acceso, roles y MFA',
            self::Otro => 'Consulta general',
        };
    }
}
