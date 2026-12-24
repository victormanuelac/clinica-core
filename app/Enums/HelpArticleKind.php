<?php

declare(strict_types=1);

namespace App\Enums;

enum HelpArticleKind: string
{
    case Guide = 'guide';
    case Training = 'training';

    public function label(): string
    {
        return match ($this) {
            self::Guide => 'Guía práctica',
            self::Training => 'Micro-capacitación',
        };
    }
}
