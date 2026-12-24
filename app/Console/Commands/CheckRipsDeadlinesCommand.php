<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Rips\RipsDeadlineAlertService;
use Illuminate\Console\Command;

class CheckRipsDeadlinesCommand extends Command
{
    protected $signature = 'clinica:check-rips-deadlines';

    protected $description = 'Evalúa el semáforo de 22 días hábiles FEV-RIPS (Res. 948/2026) y envía alertas sin PHI a facturadores y administradores IPS.';

    public function handle(RipsDeadlineAlertService $service): int
    {
        $summary = $service->dispatchDailyAlerts();

        $this->info(sprintf(
            'Semáforo 22 días verificado: %d clínica(s), %d factura(s) urgentes (naranja/rojo), %d alerta(s) enviadas.',
            $summary['tenants_checked'],
            $summary['urgent_invoices'],
            $summary['notifications_sent'],
        ));

        return self::SUCCESS;
    }
}
