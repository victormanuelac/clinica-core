<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Support\PurgeExpiredSupportAttachmentsAction;
use Illuminate\Console\Command;

class PurgeSupportAttachmentsCommand extends Command
{
    protected $signature = 'clinica:support-purge-attachments';

    protected $description = 'Purga adjuntos de soporte técnico expirados según política de retención Ley 1581';

    public function handle(PurgeExpiredSupportAttachmentsAction $action): int
    {
        $count = $action->handle(source: 'scheduler');

        $this->info(sprintf('Adjuntos de soporte purgados: %d', $count));

        return self::SUCCESS;
    }
}
