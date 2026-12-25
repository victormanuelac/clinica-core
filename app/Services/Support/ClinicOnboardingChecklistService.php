<?php

declare(strict_types=1);

namespace App\Services\Support;

use App\Enums\EncounterStatus;
use App\Models\CalendarSync;
use App\Models\ClinicalEncounter;
use App\Models\ClinicScheduleSetting;
use App\Models\ConsultingRoom;
use App\Models\ErpConnection;
use App\Models\PayerContract;
use App\Models\Professional;
use App\Models\RipsTransmission;
use App\Models\Tenant;
use App\Services\Tenancy\TenantFeatureService;

readonly class ClinicOnboardingChecklistService
{
    public function __construct(
        private TenantFeatureService $featureService,
    ) {}

    /**
     * Evalúa los 6 pasos reales de puesta en marcha de una IPS en clinica-core (Cero PHI).
     *
     * @return array{
     *     completed_count: int,
     *     total_count: int,
     *     percent: int,
     *     steps: array<int, array{key: string, title: string, description: string, completed: bool, route_name: string}>
     * }
     */
    public function forTenant(Tenant $tenant): array
    {
        $hasRepsAndNit = trim((string) $tenant->nit) !== '' && trim((string) $tenant->reps_code) !== '';

        $hasRoomsAndSchedule = ConsultingRoom::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->exists()
            && ClinicScheduleSetting::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->exists();

        $hasProfessionals = Professional::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->whereNotNull('rethus_number')
            ->exists();

        $hasContracts = PayerContract::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->exists();

        $needsIntegration = $this->featureService->hasFeature($tenant, 'fluvia_clinic_erp')
            || $this->featureService->hasFeature($tenant, 'google_calendar');

        $hasIntegration = ! $needsIntegration
            || ErpConnection::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('is_active', true)->exists()
            || CalendarSync::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('sync_enabled', true)
                ->where(function ($query): void {
                    $query->whereNotNull('refresh_token_encrypted')
                        ->orWhereNotNull('access_token_encrypted');
                })
                ->exists();

        $hasFirstClinicalOrRips = ClinicalEncounter::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('status', EncounterStatus::ClosedSigned->value)
            ->exists()
            || RipsTransmission::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->exists();

        $steps = [
            [
                'key' => 'reps_nit',
                'title' => '1. Identidad institucional (NIT y código REPS)',
                'description' => 'Datos legales de habilitación verificados para encabezados HCE y FEV-RIPS.',
                'completed' => $hasRepsAndNit,
                'route_name' => 'dashboard',
            ],
            [
                'key' => 'rooms_schedule',
                'title' => '2. Consultorios y horario de agenda',
                'description' => 'Al menos un consultorio activo y parámetros de jornada configurados.',
                'completed' => $hasRoomsAndSchedule,
                'route_name' => 'consulting-rooms.index',
            ],
            [
                'key' => 'professionals',
                'title' => '3. Médicos y especialistas con RETHUS',
                'description' => 'Registra al menos un profesional habilitado para agendar y firmar HCE.',
                'completed' => $hasProfessionals,
                'route_name' => 'professionals.index',
            ],
            [
                'key' => 'contracts',
                'title' => '4. Contratos pagadores (CUCON) y tarifarios',
                'description' => 'Configura convenios EPS o tarifa particular para liquidar consultas y CUPS.',
                'completed' => $hasContracts,
                'route_name' => 'contracts.index',
            ],
            [
                'key' => 'integrations',
                'title' => '5. Integraciones (Fluvia ERP / Google Calendar)',
                'description' => $needsIntegration
                    ? 'Conecta tu cuenta Fluvia clínica o Google Calendar (sin PHI).'
                    : 'No aplica a tu plan actual (marcado automáticamente como listo).',
                'completed' => $hasIntegration,
                'route_name' => $this->featureService->hasFeature($tenant, 'rips_muv') ? 'rips.index' : 'professionals.index',
            ],
            [
                'key' => 'first_hce_rips',
                'title' => '6. Primera HCE firmada o prevalidación RIPS',
                'description' => 'Cierra tu primera atención clínica con sello SHA-256 o prevalida un RIPS.',
                'completed' => $hasFirstClinicalOrRips,
                'route_name' => 'hce.index',
            ],
        ];

        $completedCount = count(array_filter($steps, static fn (array $step): bool => $step['completed']));
        $totalCount = count($steps);

        return [
            'completed_count' => $completedCount,
            'total_count' => $totalCount,
            'percent' => (int) round(($completedCount / $totalCount) * 100),
            'steps' => $steps,
        ];
    }
}
