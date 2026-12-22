<?php

declare(strict_types=1);

namespace App\Enums;

enum ValidationSeverity: string
{
    case Error = 'error';
    case Warning = 'warning';

    public function label(): string
    {
        return match ($this) {
            self::Error => 'Error bloqueante',
            self::Warning => 'Advertencia',
        };
    }
}
