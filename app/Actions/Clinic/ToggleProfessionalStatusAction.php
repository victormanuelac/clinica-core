<?php

declare(strict_types=1);

namespace App\Actions\Clinic;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Models\Professional;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use RuntimeException;

readonly class ToggleProfessionalStatusAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
    ) {}

    public function handle(Professional $professional, bool $active, User $actor): Professional
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null || $professional->tenant_id !== $tenantId) {
            throw new RuntimeException('No hay clínica activa válida para actualizar el médico.');
        }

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
