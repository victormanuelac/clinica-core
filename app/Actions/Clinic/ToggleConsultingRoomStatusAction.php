<?php

declare(strict_types=1);

namespace App\Actions\Clinic;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Models\ConsultingRoom;
use App\Models\User;
use App\Services\Tenancy\TenantQuotaService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use RuntimeException;

readonly class ToggleConsultingRoomStatusAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
        private TenantQuotaService $quotaService,
    ) {}

    public function handle(ConsultingRoom $room, bool $active, User $actor): ConsultingRoom
    {
        $tenant = $this->tenantContext->get();

        if ($tenant === null || $room->tenant_id !== $tenant->id) {
            throw new RuntimeException('No hay clínica activa válida para actualizar el consultorio.');
        }

        if ($active && ! $room->is_active) {
            $this->quotaService->assertCanAddConsultingRoom($tenant);
        }

        $tenantId = $tenant->id;

        return DB::transaction(function () use ($room, $active, $actor, $tenantId): ConsultingRoom {
            $room->update(['is_active' => $active]);

            $this->auditLog->handle(
                action: AuditAction::Update,
                auditable: $room,
                actor: $actor,
                metadata: [
                    'code' => $room->code,
                    'is_active' => $active,
                ],
                tenantId: $tenantId,
            );

            return $room;
        });
    }
}
