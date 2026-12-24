<?php

declare(strict_types=1);

namespace App\Enums;

enum SaasInvoiceStatus: string
{
    case Draft = 'draft';
    case Issued = 'issued';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case Overdue = 'overdue';
    case Voided = 'voided';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Issued => 'Emitida',
            self::PartiallyPaid => 'Abono parcial',
            self::Paid => 'Pagada',
            self::Overdue => 'Vencida',
            self::Voided => 'Anulada',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Draft => 'neutral',
            self::Issued => 'info',
            self::PartiallyPaid => 'warning',
            self::Paid => 'success',
            self::Overdue => 'danger',
            self::Voided => 'neutral',
        };
    }

    public function isSettled(): bool
    {
        return in_array($this, [self::Paid, self::Voided], true);
    }
}
