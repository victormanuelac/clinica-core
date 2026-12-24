<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Landlord\ReconcileFluviaSaasInvoicesAction;
use Illuminate\Console\Command;

class ReconcileFluviaSaasInvoicesCommand extends Command
{
    protected $signature = 'clinica:saas-reconcile-fluvia';

    protected $description = 'Concilia contra Fluvia ERP el estado real de las facturas SaaS abiertas o vencidas (red anti-webhook perdido).';

    public function handle(ReconcileFluviaSaasInvoicesAction $action): int
    {
        $summary = $action->handle();

        $this->info(sprintf(
            'Reconciliación Fluvia SaaS: %d factura(s) verificada(s), %d liquidada(s)/actualizada(s), %d error(es).',
            $summary['checked'],
            $summary['settled'],
            $summary['failed'],
        ));

        return self::SUCCESS;
    }
}
