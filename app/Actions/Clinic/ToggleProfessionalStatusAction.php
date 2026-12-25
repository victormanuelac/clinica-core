<?php

declare(strict_types=1);

namespace App\Actions\Clinic;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Models\Professional;
use App\Models\User;
use App\Services\Tenancy\TenantQuotaService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use RuntimeException;

readonly class ToggleProfessionalStatusAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
        private TenantQuotaService $quotaService,
    ) {}

    public function handle(Professional $professional, bool $active, User $actor): Professional
    {
        $tenant = $this->tenantContext->get();

        if ($tenant === null || $professional->tenant_id !== $tenant->id) {
            throw new RuntimeException('No hay clínica activa válida para actualizar el médico.');
        }

        if ($active && ! $professional->is_active) {
            $this->quotaService->assertCanAddProfessional($tenant);
        }

        $tenantId = $tenant->id;

        return DB::transaction(function () use ($professional, $active, $actor, $tenantId): Professional {
            $professional->update(['is_active' => $active]);

            $this->auditLog->handle(
                action: AuditAction::Update,
                auditable: $professional,
                actor: $actor,
                metadata: [
                    'professional_id' => $professional->id,
                    'is_active' => $active,
                ],
                tenantId: $tenantId,
            );

            return $professional;
        });
    }
}
