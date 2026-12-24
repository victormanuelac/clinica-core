<?php

declare(strict_types=1);

namespace App\Services\Landlord;

use App\Enums\BillingMode;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use Illuminate\Support\Facades\DB;

readonly class LandlordMetricsService
{
    /**
     * KPIs agregados del Panel Landlord estrictamente sin PHI.
     *
     * @return array{
     *     active_tenants: int,
     *     trial_tenants: int,
     *     suspended_tenants: int,
     *     archived_tenants: int,
     *     total_tenants: int,
     *     expiring_trials_count: int,
     *     past_due_count: int,
     *     estimated_mrr_cop: float,
     *     total_active_users: int,
     * }
     */
    public function overview(): array
    {
        $statusCounts = Tenant::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $active = (int) ($statusCounts[TenantStatus::Active->value] ?? 0);
        $trial = (int) ($statusCounts[TenantStatus::Trial->value] ?? 0);
        $suspended = (int) ($statusCounts[TenantStatus::Suspended->value] ?? 0);
        $archived = (int) ($statusCounts[TenantStatus::Archived->value] ?? 0);

        $latestSubIds = TenantSubscription::query()
            ->selectRaw('MAX(id) as id')
            ->groupBy('tenant_id')
            ->pluck('id');

        $latestSubs = TenantSubscription::query()
            ->whereIn('id', $latestSubIds)
            ->get();

        $mrr = 0.0;
        $expiringTrials = 0;
        $pastDue = 0;
        $soonLimit = now()->utc()->addDays(7);

        foreach ($latestSubs as $sub) {
            if (
                $sub->billing_mode === BillingMode::FluviaAuto
                && in_array($sub->status, [SubscriptionStatus::Active, SubscriptionStatus::PastDue], true)
            ) {
                $mrr += $sub->monthlyEquivalentCop();
            }

            if ($sub->status === SubscriptionStatus::Trialing && $sub->trial_ends_at !== null && $sub->trial_ends_at->lessThanOrEqualTo($soonLimit)) {
                $expiringTrials++;
            }

            if ($sub->status === SubscriptionStatus::PastDue) {
                $pastDue++;
            }
        }

        $totalActiveUsers = (int) DB::table('tenant_user')
            ->where('is_active', true)
            ->distinct('user_id')
            ->count('user_id');

        return [
            'active_tenants' => $active,
            'trial_tenants' => $trial,
            'suspended_tenants' => $suspended,
            'archived_tenants' => $archived,
            'total_tenants' => $active + $trial + $suspended + $archived,
            'expiring_trials_count' => $expiringTrials,
            'past_due_count' => $pastDue,
            'estimated_mrr_cop' => round($mrr, 2),
            'total_active_users' => $totalActiveUsers,
        ];
    }

    /**
     * Métricas agregadas sin PHI de una clínica específica para la Ficha 360°.
     *
     * @return array{
     *     monthly_encounters: int,
     *     pending_rips_without_cuv: int,
     *     active_contracts: int,
     *     connected_google_calendars: int,
     *     fluvia_connected: bool,
     *     fluvia_failed_24h: int,
     *     has_clinical_records: bool,
     * }
     */
    public function tenantOperationalSummary(Tenant $tenant): array
    {
        $monthStart = now()->startOfMonth()->utc();

        $monthlyEncounters = (int) DB::table('clinical_encounters')
            ->where('tenant_id', $tenant->id)
            ->where('opened_at', '>=', $monthStart)
            ->count();

        $pendingRips = (int) DB::table('rips_transmissions')
            ->where('tenant_id', $tenant->id)
            ->whereNull('cuv_code')
            ->count();

        $activeContracts = (int) DB::table('payer_contracts')
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->count();

        $connectedCalendars = (int) DB::table('calendar_syncs')
            ->where('tenant_id', $tenant->id)
            ->where('sync_enabled', true)
            ->count();

        $fluviaConnected = DB::table('erp_connections')
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->whereNotNull('api_token_encrypted')
            ->exists();

        $fluviaFailed24h = (int) DB::table('erp_sync_logs')
            ->where('tenant_id', $tenant->id)
            ->where('status', 'failed')
            ->where('created_at', '>=', now()->subDay()->utc())
            ->count();

        return [
            'monthly_encounters' => $monthlyEncounters,
            'pending_rips_without_cuv' => $pendingRips,
            'active_contracts' => $activeContracts,
            'connected_google_calendars' => $connectedCalendars,
            'fluvia_connected' => $fluviaConnected,
            'fluvia_failed_24h' => $fluviaFailed24h,
            'has_clinical_records' => ! $tenant->canBeHardDeleted(),
        ];
    }
}
