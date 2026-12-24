<?php

declare(strict_types=1);

namespace App\Enums;

enum SupportSuggestionStatus: string
{
    case PendingReview = 'pending_review';
    case Approved = 'approved';
    case Planned = 'planned';
    case Shipped = 'shipped';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::PendingReview => 'Pendiente de moderación',
            self::Approved => 'Aprobada (votable)',
            self::Planned => 'En hoja de ruta',
            self::Shipped => 'Implementada',
            self::Declined => 'Descartada',
        };
    }

    public function isPubliclyVisible(): bool
    {
        return in_array($this, [self::Approved, self::Planned, self::Shipped], true);
    }
}
