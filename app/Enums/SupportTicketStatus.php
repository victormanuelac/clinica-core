<?php

declare(strict_types=1);

namespace App\Enums;

enum SupportTicketStatus: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case WaitingClient = 'waiting_client';
    case Resolved = 'resolved';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Abierto',
            self::InProgress => 'En progreso',
            self::WaitingClient => 'Esperando clínica',
            self::Resolved => 'Resuelto',
            self::Closed => 'Cerrado',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::InProgress => 'info',
            self::WaitingClient => 'accent',
            self::Resolved => 'success',
            self::Closed => 'neutral',
        };
    }

    public function isTerminal(): bool
    {
        return $this === self::Resolved || $this === self::Closed;
    }
}
