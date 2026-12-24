<?php

declare(strict_types=1);

namespace App\Enums;

enum SupportTicketSource: string
{
    case InApp = 'in_app';
    case ErrorReport = 'error_report';
    case ProactiveSystem = 'proactive_system';
    case Email = 'email';

    public function label(): string
    {
        return match ($this) {
            self::InApp => 'Portal clínico',
            self::ErrorReport => 'Reporte desde error',
            self::ProactiveSystem => 'Proactivo sistema',
            self::Email => 'Correo alterno',
        };
    }
}
