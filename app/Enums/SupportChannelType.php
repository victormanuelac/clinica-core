<?php

declare(strict_types=1);

namespace App\Enums;

enum SupportChannelType: string
{
    case Telegram = 'telegram';
    case WhatsApp = 'whatsapp';

    public function label(): string
    {
        return match ($this) {
            self::Telegram => 'Telegram',
            self::WhatsApp => 'WhatsApp Business',
        };
    }
}
