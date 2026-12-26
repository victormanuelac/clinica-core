<?php

declare(strict_types=1);

namespace App\Actions\Clinic;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use RuntimeException;

readonly class UpdateVisitFeeBaseAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
    ) {}

    /**
     * Define si el porcentaje de los especialistas visitantes incluye los medicamentos dispensados.
     *
     * Solo afecta las liquidaciones siguientes: las ya hechas conservan su valor.
     */
    public function handle(bool $includesMedications, User $actor): Tenant
    {
        $tenant = $this->tenantContext->get() ?? throw new RuntimeException('No hay clínica activa para guardar la configuración.');

        return DB::transaction(function () use ($tenant, $includesMedications, $actor): Tenant {
            $previous = $tenant->visit_fee_includes_medications;
            $tenant->update(['visit_fee_includes_medications' => $includesMedications]);

            if ($tenant->wasChanged('visit_fee_includes_medications')) {
                $this->auditLog->handle(
                    action: AuditAction::Update,
                    auditable: $tenant,
                    actor: $actor,
                    metadata: ['setting' => 'visit_fee_includes_medications', 'from' => (bool) $previous, 'to' => $includesMedications],
                    tenantId: $tenant->id,
                );
            }

            return $tenant;
        });
    }
}
