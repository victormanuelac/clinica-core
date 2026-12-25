<?php

declare(strict_types=1);

namespace App\Services\Support;

use App\Enums\MuvStatus;
use App\Models\CalendarSync;
use App\Models\ErpSyncLog;
use App\Models\RipsTransmission;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Services\Tenancy\TenantQuotaService;

readonly class SupportTechnicalDiagnosticsService
{
    public function __construct(
        private TenantQuotaService $quotaService,
    ) {}

    /**
     * Diagnóstico técnico agregado estrictamente SIN PHI para el operador Landlord.
     * Reemplaza cualquier impersonación sobre vistas clínicas (Res. 1995/1999 y Ley 1581).
     *
     * @return array{
     *     request_id: string|null,
     *     route: string|null,
     *     role: string|null,
     *     browser: string|null,
     *     plan_name: string,
     *     subscription_status: string,
     *     tenant_status: string,
     *     erp_failures_24h: int,
     *     rips_rejected_7d: int,
     *     rips_pending_7d: int,
     *     calendar_syncs_active: int,
     *     calendar_syncs_error: int,
     *     quotas: array{
     *         users: array{used: int, limit: int|null, exceeded: bool},
     *         professionals: array{used: int, limit: int|null, exceeded: bool},
     *         consulting_rooms: array{used: int, limit: int|null, exceeded: bool}
     *     }|array<never, never>
     * }
     */
    public function forTicket(SupportTicket $ticket): array
    {
        $tenant = Tenant::query()
            ->with(['currentSubscription.plan'])
            ->find($ticket->tenant_id);

        if (! $tenant instanceof Tenant) {
            return [
                'request_id' => $ticket->context_request_id,
                'route' => $ticket->context_route,
                'role' => $ticket->context_role,
                'browser' => $ticket->context_browser,
                'plan_name' => 'Sin asignar',
                'subscription_status' => 'N/A',
                'tenant_status' => 'Desconocido',
                'erp_failures_24h' => 0,
                'rips_rejected_7d' => 0,
                'rips_pending_7d' => 0,
                'calendar_syncs_active' => 0,
                'calendar_syncs_error' => 0,
                'quotas' => [],
            ];
        }

        $subscription = $tenant->currentSubscription;

        $erpFailures24h = ErpSyncLog::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('status', 'failed')
            ->where('created_at', '>=', now()->utc()->subDay())
            ->count();

        $ripsRejected7d = RipsTransmission::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('muv_status', MuvStatus::Rejected->value)
            ->where('updated_at', '>=', now()->utc()->subDays(7))
            ->count();

        $ripsPending7d = RipsTransmission::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->whereIn('muv_status', [MuvStatus::Pending->value, MuvStatus::Prevalidated->value, MuvStatus::Queued->value])
            ->where('updated_at', '>=', now()->utc()->subDays(7))
            ->count();

        $calendarActive = CalendarSync::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('sync_enabled', true)
            ->where(function ($query): void {
                $query->whereNotNull('refresh_token_encrypted')
                    ->orWhereNotNull('access_token_encrypted');
            })
            ->count();

        $calendarError = CalendarSync::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('sync_enabled', true)
            ->whereNull('refresh_token_encrypted')
            ->whereNull('access_token_encrypted')
            ->count();

        return [
            'request_id' => $ticket->context_request_id,
            'route' => $ticket->context_route,
            'role' => $ticket->context_role,
            'browser' => $ticket->context_browser,
            'plan_name' => $subscription?->plan->name ?? 'Sin plan',
            'subscription_status' => $subscription?->status->label() ?? 'Sin suscripción',
            'tenant_status' => $tenant->status->label(),
            'erp_failures_24h' => $erpFailures24h,
            'rips_rejected_7d' => $ripsRejected7d,
            'rips_pending_7d' => $ripsPending7d,
            'calendar_syncs_active' => $calendarActive,
            'calendar_syncs_error' => $calendarError,
            'quotas' => $this->quotaService->summaryForTenant($tenant),
        ];
    }
}
