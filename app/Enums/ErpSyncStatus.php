<?php

declare(strict_types=1);

namespace App\Enums;

enum ErpSyncStatus: string
{
    case Queued = 'queued';
    case Synced = 'synced';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'En cola',
            self::Synced => 'Sincronizado',
            self::Failed => 'Fallido',
        };
    }
}
