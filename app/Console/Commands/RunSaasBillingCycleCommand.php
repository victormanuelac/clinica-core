<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Landlord\EvaluateSaasBillingLifecycleAction;
use Illuminate\Console\Command;

class RunSaasBillingCycleCommand extends Command
{
    protected $signature = 'clinica:saas-billing-cycle';

    protected $description = 'Ejecuta el ciclo diario de facturación SaaS: downgrades al corte, emisión en Fluvia, días de gracia y auto-suspensión por mora.';

    public function handle(EvaluateSaasBillingLifecycleAction $action): int
    {
        $summary = $action->handle();

        $this->info(sprintf(
            'Ciclo SaaS ejecutado: %d factura(s) emitida(s), %d clínica(s) en gracia, %d auto-suspendida(s), %d cambio(s) de plan aplicado(s).',
            $summary['invoices_emitted'],
            $summary['entered_grace'],
            $summary['auto_suspended'],
            $summary['plans_switched'],
        ));

        return self::SUCCESS;
    }
}
