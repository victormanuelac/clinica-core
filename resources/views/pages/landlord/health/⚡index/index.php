<?php

declare(strict_types=1);

use App\Enums\SaasInvoiceStatus;
use App\Models\SaasInvoice;
use App\Models\Tenant;
use App\Services\Landlord\LandlordMetricsService;
use App\Services\Rips\RipsDeadlineAlertService;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Layout('layouts::landlord')] #[Title('Salud del Sistema · Landlord')] class extends Component
{
    public function mount(): void
    {
        $this->authorize('viewAny', Tenant::class);
    }

    /**
     * Resumen operativo agregado por clínica (estrictamente sin PHI).
     *
     * @return array<int, array{
     *     tenant_id: int,
     *     name: string,
     *     subdomain: string,
     *     status_label: string,
     *     status_variant: string,
     *     plan_name: string,
     *     fluvia_failed_24h: int,
     *     rips_red_count: int,
     *     rips_orange_count: int,
     *     overdue_saas_invoices: int,
     * }>
     */
    #[Computed]
    public function clinicHealthRows(): array
    {
        $tenants = Tenant::query()
            ->with(['currentSubscription.plan'])
            ->orderBy('name')
            ->get();

        $ripsAlertService = app(RipsDeadlineAlertService::class);
        $since24h = now()->subDay()->utc();
        $rows = [];

        foreach ($tenants as $tenant) {
            $rips = $ripsAlertService->evaluateForTenant($tenant);
            $failedErp24h = (int) DB::table('erp_sync_logs')
                ->where('tenant_id', $tenant->id)
                ->where('status', 'failed')
                ->where('created_at', '>=', $since24h)
                ->count();

            $overdueSaas = SaasInvoice::query()
                ->where('tenant_id', $tenant->id)
                ->where('status', SaasInvoiceStatus::Overdue->value)
                ->count();

            $sub = $tenant->currentSubscription;
            $plan = $sub?->plan;

            $rows[] = [
                'tenant_id' => $tenant->id,
                'name' => $tenant->name,
                'subdomain' => $tenant->subdomain,
                'status_label' => $tenant->status->label(),
                'status_variant' => $tenant->status->badgeVariant(),
                'plan_name' => $plan !== null ? $plan->name : 'Sin plan',
                'fluvia_failed_24h' => $failedErp24h,
                'rips_red_count' => count($rips['red']),
                'rips_orange_count' => count($rips['orange']),
                'overdue_saas_invoices' => $overdueSaas,
            ];
        }

        return $rows;
    }

    /**
     * @return array{
     *     failed_jobs: int,
     *     global_rips_red: int,
     *     global_fluvia_failed_24h: int,
     *     expiring_trials: int,
     * }
     */
    #[Computed]
    public function systemKpis(): array
    {
        $rows = $this->clinicHealthRows();
        $overview = app(LandlordMetricsService::class)->overview();

        return [
            'failed_jobs' => (int) DB::table('failed_jobs')->count(),
            'global_rips_red' => array_sum(array_column($rows, 'rips_red_count')),
            'global_fluvia_failed_24h' => array_sum(array_column($rows, 'fluvia_failed_24h')),
            'expiring_trials' => $overview['expiring_trials_count'],
        ];
    }
};
