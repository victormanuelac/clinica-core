<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Support\GenerateProactiveSupportTicketsAction;
use Illuminate\Console\Command;

class RunProactiveSupportCheckCommand extends Command
{
    protected $signature = 'clinica:support-proactive-check {--min-failures=3}';

    protected $description = 'Detecta fallos técnicos repetidos (Fluvia ERP / MUV) y abre tickets proactivos sin PHI';

    public function handle(GenerateProactiveSupportTicketsAction $action): int
    {
        $minFailures = max(1, (int) $this->option('min-failures'));
        $result = $action->handle(minFailures: $minFailures, source: 'scheduler');

        $this->info(sprintf(
            'Tickets proactivos creados: %d · Omitidos por duplicado: %d',
            $result['created'],
            $result['skipped_duplicates'],
        ));

        return self::SUCCESS;
    }
}
