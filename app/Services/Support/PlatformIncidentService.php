<?php

declare(strict_types=1);

namespace App\Services\Support;

use App\Enums\PlatformIncidentStatus;
use App\Models\PlatformIncident;
use App\Models\PlatformIncidentTenant;
use App\Models\Tenant;
use App\Services\Tenancy\TenantFeatureService;
use Illuminate\Support\Collection;

readonly class PlatformIncidentService
{
    /** @var array<string, string> */
    private const array MODULE_FEATURE_MAP = [
        'rips_muv' => 'rips_muv',
        'fluvia_erp' => 'fluvia_clinic_erp',
        'google_calendar' => 'google_calendar',
        'visiting_specialists' => 'visiting_specialists',
    ];

    public function __construct(
        private TenantFeatureService $featureService,
    ) {}

    /**
     * Incidentes y mantenimientos activos relevantes para una clínica (filtrados por plan SaaS).
     *
     * @return Collection<int, array{incident: PlatformIncident, already_reported: bool, affected_count: int}>
     */
    public function activeForTenant(Tenant $tenant): Collection
    {
        $incidents = PlatformIncident::query()
            ->where('status', '!=', PlatformIncidentStatus::Resolved->value)
            ->withCount('affectedTenants')
            ->orderByDesc('id')
            ->get();

        $reportedIds = PlatformIncidentTenant::query()
            ->where('tenant_id', $tenant->id)
            ->whereIn('platform_incident_id', $incidents->pluck('id'))
            ->pluck('platform_incident_id')
            ->all();

        $result = collect();

        foreach ($incidents as $incident) {
            if (! $this->isRelevantForTenant($incident, $tenant)) {
                continue;
            }

            $result->push([
                'incident' => $incident,
                'already_reported' => in_array($incident->id, $reportedIds, true),
                'affected_count' => (int) ($incident->affected_tenants_count ?? 0),
            ]);
        }

        return $result;
    }

    /**
     * Resumen público sin PHI ni nombres de clínicas para /estado y /api/status.
     *
     * @return array{
     *     overall: string,
     *     overall_label: string,
     *     components: array<int, array{key: string, name: string, status: string, label: string}>,
     *     active_incidents: array<int, array{id: int, kind: string, severity: string, status: string, status_label: string, title: string, public_message: string, affected_modules: array<int, string>, starts_at: string, ends_at: string|null}>,
     *     recent_resolved: array<int, array{id: int, kind: string, title: string, resolved_at: string|null}>,
     *     support_email: string,
     * }
     */
    public function publicStatusSummary(): array
    {
        $active = PlatformIncident::query()
            ->where('status', '!=', PlatformIncidentStatus::Resolved->value)
            ->orderByDesc('id')
            ->get();

        $resolved = PlatformIncident::query()
            ->where('status', PlatformIncidentStatus::Resolved->value)
            ->where('resolved_at', '>=', now()->utc()->subDays(14))
            ->orderByDesc('resolved_at')
            ->limit(5)
            ->get();

        $componentDefinitions = [
            'portal_clinico' => 'Portal clínico y HCE',
            'rips_muv' => 'Motor FEV-RIPS y pasarela MUV',
            'fluvia_erp' => 'Integración Fluvia ERP',
            'google_calendar' => 'Agenda y Google Calendar',
        ];

        $components = [];
        $worst = 'operational';

        foreach ($componentDefinitions as $key => $name) {
            $status = 'operational';

            foreach ($active as $incident) {
                $modules = $incident->affected_modules ?? [];

                if ($modules !== [] && ! in_array($key, $modules, true)) {
                    continue;
                }

                if ($incident->severity->value === 'outage') {
                    $status = 'outage';
                    $worst = 'outage';
                } elseif ($incident->severity->value === 'degraded' && $status !== 'outage') {
                    $status = 'degraded';

                    if ($worst !== 'outage') {
                        $worst = 'degraded';
                    }
                } elseif ($status === 'operational' && $incident->kind->value === 'maintenance') {
                    $status = 'maintenance';

                    if ($worst === 'operational') {
                        $worst = 'maintenance';
                    }
                }
            }

            $components[] = [
                'key' => $key,
                'name' => $name,
                'status' => $status,
                'label' => match ($status) {
                    'outage' => 'Interrupción',
                    'degraded' => 'Degradado',
                    'maintenance' => 'Mantenimiento',
                    default => 'Operativo',
                },
            ];
        }

        return [
            'overall' => $worst,
            'overall_label' => match ($worst) {
                'outage' => 'Interrupción parcial detectada',
                'degraded' => 'Rendimiento degradado en un servicio',
                'maintenance' => 'Ventana de mantenimiento activa o programada',
                default => 'Todos los sistemas operativos',
            },
            'components' => $components,
            'active_incidents' => $active->map(static fn (PlatformIncident $i): array => [
                'id' => $i->id,
                'kind' => $i->kind->value,
                'severity' => $i->severity->value,
                'status' => $i->status->value,
                'status_label' => $i->status->label(),
                'title' => $i->title,
                'public_message' => $i->public_message,
                'affected_modules' => $i->affected_modules ?? [],
                'starts_at' => $i->starts_at->toIso8601String(),
                'ends_at' => $i->ends_at?->toIso8601String(),
            ])->all(),
            'recent_resolved' => $resolved->map(static fn (PlatformIncident $i): array => [
                'id' => $i->id,
                'kind' => $i->kind->value,
                'title' => $i->title,
                'resolved_at' => $i->resolved_at?->toIso8601String(),
            ])->all(),
            'support_email' => (string) config('clinica.support.fallback_email', 'soporte@clinica.cloud'),
        ];
    }

    private function isRelevantForTenant(PlatformIncident $incident, Tenant $tenant): bool
    {
        $modules = $incident->affected_modules ?? [];

        if ($modules === []) {
            return true;
        }

        foreach ($modules as $module) {
            $feature = self::MODULE_FEATURE_MAP[$module] ?? null;

            if ($feature === null || $this->featureService->hasFeature($tenant, $feature)) {
                return true;
            }
        }

        return false;
    }
}
