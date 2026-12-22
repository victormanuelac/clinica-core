<?php

declare(strict_types=1);

namespace App\Enums;

enum AuditAction: string
{
    case View = 'view';
    case Create = 'create';
    case Update = 'update';
    case Sign = 'sign';
    case Addendum = 'addendum';
    case Export = 'export';
    case RipsSubmit = 'rips_submit';
    case Login = 'login';
    case PermissionChange = 'permission_change';

    public function label(): string
    {
        return match ($this) {
            self::View => 'Consulta',
            self::Create => 'Creación',
            self::Update => 'Actualización',
            self::Sign => 'Firma inmutable',
            self::Addendum => 'Nota aclaratoria',
            self::Export => 'Exportación PDF/ZIP',
            self::RipsSubmit => 'Envío RIPS MUV',
            self::Login => 'Inicio de sesión',
            self::PermissionChange => 'Cambio de permisos',
        };
    }
}
