<?php

declare(strict_types=1);

namespace App\Actions\Support;

use App\Actions\Landlord\RecordLandlordAuditLogAction;
use App\Enums\ClinicRole;
use App\Enums\LandlordAuditAction;
use App\Enums\MuvStatus;
use App\Enums\SupportTicketCategory;
use App\Enums\SupportTicketPriority;
use App\Enums\SupportTicketSource;
use App\Enums\SupportTicketStatus;
use App\Enums\TenantStatus;
use App\Models\ErpSyncLog;
use App\Models\RipsTransmission;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\User;

readonly class GenerateProactiveSupportTicketsAction
{
    public function __construct(
        private CreateSupportTicketAction $createTicket,
        private RecordLandlordAuditLogAction $landlordAuditLog,
    ) {}

    /**
     * Genera tickets proactivos técnicos (Cero PHI) cuando una clínica presenta fallos repetidos
     * en Fluvia ERP o rechazos acumulados en RIPS/MUV.
     *
     * @return array{created: int, skipped_duplicates: int}
     */
    public function handle(int $minFailures = 3, string $source = 'scheduler'): array
    {
        $tenants = Tenant::query()
            ->whereIn('status', [TenantStatus::Active->value, TenantStatus::Trial->value])
            ->where('is_active', true)
            ->get();

        $created = 0;
        $skipped = 0;

        foreach ($tenants as $tenant) {
            $erpFailures = ErpSyncLog::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('status', 'failed')
                ->where('created_at', '>=', now()->utc()->subDay())
                ->count();

            if ($erpFailures >= $minFailures) {
                $opened = $this->openIfNotDuplicate(
                    tenant: $tenant,
                    category: SupportTicketCategory::FluviaErp,
                    priority: SupportTicketPriority::High,
                    subject: sprintf('Alerta proactiva: %d fallos de sincronización con Fluvia ERP (24 h)', $erpFailures),
                    body: sprintf(
                        'Nuestro monitoreo técnico detectó %d fallos de sincronización hacia Fluvia ERP en las últimas 24 horas (sin consultar datos clínicos). Revisa la vigencia del token de integración o el turno de caja activo; nuestro equipo hará seguimiento.',
                        $erpFailures,
                    ),
                    source: $source,
                );

                $opened ? $created++ : $skipped++;
            }

            $muvRejections = RipsTransmission::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('muv_status', MuvStatus::Rejected->value)
                ->where('updated_at', '>=', now()->utc()->subDays(3))
                ->count();

            if ($muvRejections >= $minFailures) {
                $opened = $this->openIfNotDuplicate(
                    tenant: $tenant,
                    category: SupportTicketCategory::RipsMuv,
                    priority: SupportTicketPriority::High,
                    subject: sprintf('Alerta proactiva: %d transmisiones RIPS/MUV rechazadas (72 h)', $muvRejections),
                    body: sprintf(
                        'El monitoreo técnico detectó %d rechazos recientes en validaciones MUV (Res. 948/2026) sin acceder a datos de pacientes. Te ayudamos a revisar las reglas reportadas para proteger el plazo legal de 22 días hábiles.',
                        $muvRejections,
                    ),
                    source: $source,
                );

                $opened ? $created++ : $skipped++;
            }
        }

        return [
            'created' => $created,
            'skipped_duplicates' => $skipped,
        ];
    }

    private function openIfNotDuplicate(
        Tenant $tenant,
        SupportTicketCategory $category,
        SupportTicketPriority $priority,
        string $subject,
        string $body,
        string $source,
    ): bool {
        $exists = SupportTicket::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('category', $category->value)
            ->where('source', SupportTicketSource::ProactiveSystem->value)
            ->whereNotIn('status', [SupportTicketStatus::Resolved->value, SupportTicketStatus::Closed->value])
            ->where('created_at', '>=', now()->utc()->subDays(3))
            ->exists();

        if ($exists) {
            return false;
        }

        $requester = $this->resolveAdminUser($tenant);

        if (! $requester instanceof User) {
            return false;
        }

        $ticket = $this->createTicket->handle(
            tenant: $tenant,
            requester: $requester,
            data: [
                'category' => $category,
                'priority' => $priority,
                'source' => SupportTicketSource::ProactiveSystem,
                'subject' => $subject,
                'body' => $body,
                'context_route' => 'monitor.proactive',
                'context_role' => ClinicRole::AdminIps->value,
            ],
        );

        $this->landlordAuditLog->handle(
            action: LandlordAuditAction::ProactiveTicketCreate,
            auditable: $ticket,
            actor: null,
            targetTenantId: $tenant->id,
            metadata: [
                'ticket_number' => $ticket->ticket_number,
                'category' => $category->value,
            ],
            source: $source,
        );

        return true;
    }

    private function resolveAdminUser(Tenant $tenant): ?User
    {
        $previousTeamId = getPermissionsTeamId();
        setPermissionsTeamId($tenant->id);

        try {
            $users = $tenant->users()->wherePivot('is_active', true)->get();

            foreach ($users as $user) {
                if ($user->hasRole(ClinicRole::AdminIps->value)) {
                    return $user;
                }
            }

            return $users->first();
        } finally {
            setPermissionsTeamId($previousTeamId);
        }
    }
}
