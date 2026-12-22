<?php

declare(strict_types=1);

namespace App\Enums;

enum DianInvoiceStatus: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case NotApplicable = 'not_applicable';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Sent => 'Enviada DIAN',
            self::Accepted => 'Aceptada DIAN',
            self::Rejected => 'Rechazada DIAN',
            self::NotApplicable => 'Sin factura (no aplica)',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Draft, self::NotApplicable => 'neutral',
            self::Sent => 'info',
            self::Accepted => 'success',
            self::Rejected => 'danger',
        };
    }
}
