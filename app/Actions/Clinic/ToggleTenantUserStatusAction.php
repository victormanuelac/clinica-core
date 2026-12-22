<?php

declare(strict_types=1);

namespace App\Actions\Clinic;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

readonly class ToggleTenantUserStatusAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
    ) {}

    public function handle(User $target, bool $active, User $actor): User
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null) {
            throw new RuntimeException('No hay clínica activa válida para actualizar el usuario.');
        }

        if ($target->id === $actor->id && ! $active) {
            throw ValidationException::withMessages([
                'is_active' => 'No puedes inactivar tu propio usuario.',
            ]);
        }

        return DB::transaction(function () use ($target, $active, $actor, $tenantId): User {
            $belongs = $target->tenants()->where('tenants.id', $tenantId)->exists();

            if (! $belongs) {
                throw new RuntimeException('El usuario no pertenece a la clínica activa.');
            }

            $target->tenants()->updateExistingPivot($tenantId, ['is_active' => $active]);

            $this->auditLog->handle(
                action: AuditAction::Update,
                auditable: $target,
                actor: $actor,
                metadata: [
                    'target_user_id' => $target->id,
                    'is_active' => $active,
                ],
                tenantId: $tenantId,
            );

            return $target;
        });
    }
}
