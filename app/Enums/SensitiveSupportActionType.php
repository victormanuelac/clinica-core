<?php

declare(strict_types=1);

namespace App\Enums;

enum SensitiveSupportActionType: string
{
    case ChangeAdminIps = 'change_admin_ips';
    case ChangeBillingEmail = 'change_billing_email';
    case ChangeSubdomain = 'change_subdomain';
    case RequestSuspension = 'request_suspension';

    public function label(): string
    {
        return match ($this) {
            self::ChangeAdminIps => 'Cambio de Administrador IPS',
            self::ChangeBillingEmail => 'Cambio de correo de facturación',
            self::ChangeSubdomain => 'Cambio de subdominio institucional',
            self::RequestSuspension => 'Solicitud de suspensión de sede',
        };
    }
}
