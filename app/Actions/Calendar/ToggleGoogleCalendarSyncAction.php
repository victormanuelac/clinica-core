<?php

declare(strict_types=1);

namespace App\Actions\Calendar;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Models\CalendarSync;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use RuntimeException;

readonly class ToggleGoogleCalendarSyncAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
    ) {}

    public function handle(CalendarSync $sync, bool $enabled, User $actor): CalendarSync
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null || $sync->tenant_id !== $tenantId) {
            throw new RuntimeException('No hay clínica activa válida para modificar Google Calendar.');
        }

        return DB::transaction(function () use ($sync, $enabled, $actor, $tenantId): CalendarSync {
            $locked = CalendarSync::query()->lockForUpdate()->findOrFail($sync->id);

            $locked->update([
                'sync_enabled' => $enabled,
                'hide_patient_pii' => true,
            ]);

            $this->auditLog->handle(
                action: AuditAction::Update,
                auditable: $locked,
                actor: $actor,
                metadata: [
                    'professional_id' => $locked->professional_id,
                    'sync_enabled' => $enabled,
                ],
                tenantId: $tenantId,
            );

            return $locked;
        });
    }
}
