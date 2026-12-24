<?php

declare(strict_types=1);

namespace App\Actions\Landlord;

use App\Enums\LandlordAuditAction;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

readonly class DeleteEmptyTenantAction
{
    public function __construct(
        private RecordLandlordAuditLogAction $auditLog,
    ) {}

    /**
     * Elimina físicamente un tenant únicamente si no tiene registros clínicos, fiscales ni auditoría clínica (Res. 1995/1999).
     */
    public function handle(Tenant $tenant, string $confirmedSubdomain, User $actor): void
    {
        if (Str::lower(trim($confirmedSubdomain)) !== Str::lower($tenant->subdomain)) {
            throw ValidationException::withMessages([
                'confirm_subdomain' => sprintf('Debe escribir exactamente el subdominio "%s" para confirmar la eliminación.', $tenant->subdomain),
            ]);
        }

        DB::transaction(function () use ($tenant, $actor): void {
            $locked = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);

            if (! $locked->canBeHardDeleted()) {
                throw ValidationException::withMessages([
                    'delete' => 'Prohibido eliminar una clínica que ya cuenta con pacientes, historias clínicas, facturas o auditoría clínica (Res. 1995/1999). Utilice la opción Archivar.',
                ]);
            }

            $tenantId = $locked->id;
            $subdomain = $locked->subdomain;
            $nit = $locked->nit;

            $this->auditLog->handle(
                action: LandlordAuditAction::TenantDelete,
                auditable: Tenant::class,
                actor: $actor,
                targetTenantId: $tenantId,
                metadata: [
                    'subdomain' => $subdomain,
                    'nit' => $nit,
                    'name' => $locked->name,
                ],
                auditableId: (string) $tenantId,
            );

            // Limpiar tablas operativas vacías asociadas al tenant antes de borrarlo
            DB::table('model_has_roles')->where('tenant_id', $tenantId)->delete();
            DB::table('model_has_permissions')->where('tenant_id', $tenantId)->delete();
            DB::table('roles')->where('tenant_id', $tenantId)->delete();
            DB::table('clinic_schedule_settings')->where('tenant_id', $tenantId)->delete();
            DB::table('tenant_subscriptions')->where('tenant_id', $tenantId)->delete();
            DB::table('tenant_user')->where('tenant_id', $tenantId)->delete();

            $locked->delete();
        });
    }
}
